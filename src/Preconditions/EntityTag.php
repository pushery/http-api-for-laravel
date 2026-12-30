<?php

declare(strict_types=1);

namespace Pushery\HttpApi\Preconditions;

use DateTimeInterface;
use Error;
use ErrorException;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\CastsInboundAttributes;
use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Casts\AsCollection;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;
use stdClass;

/**
 * The entity tag of a model, as the `ETag` header carries it: the version of the resource a response shows and a change
 * is held against.
 *
 * The tag is taken from the model's row as the database holds it, read again by the model's key, so an answer, a later
 * read and the check of a change all compare the same thing, whatever the model held in memory. A model that
 * implements {@see HasEntityVersion} is tagged by the version it names. Every other model is tagged by every column of
 * its row: any change that reaches the database changes the tag, two within the same second included, while the
 * representation a request asks for through `include` or `fields` changes nothing, so the tag of one representation
 * holds for every other. The row is signed with the application key rather than hashed, so a tag gives nothing away
 * about the columns it covers, a hidden one included.
 *
 * The row can change between the read of a model and the tag of its answer, and the tag of the changed row would name
 * a version the client has not seen. So {@see self::ofShown()} gives no tag where the model no longer shows its row.
 * Every column the model holds is compared with the row's, by the rule Eloquent decides a change to save with, under
 * which a date or a number in another notation can be the same value. A column cast to `array`, `json`,
 * `json:unicode`, `object`, `collection`, `AsArrayObject` or `AsCollection` is compared as a JSON document instead:
 * the order of the keys in an object does not count, which a database may store in an order of its own, while the
 * order of a list, the type of every value and the difference between an object and a list do. A column cast to `date`
 * or `immutable_date` without a format is the same where the day is, both values read as the model reads them. Under a
 * format of its own the model keeps the time, and a resource can show it, so such a column is compared by Eloquent's
 * rule: another time of the same day is another value. Every point in time that rule compares, there and under any
 * other cast, counts to the precision of the model's date format: without a `$dateFormat` of its own that is the
 * second, and two times within the same second are the same value. A column any other class casts, `AsFluent` or a
 * cast of the application, is also the same where both values are texts of the same JSON document. A single number is
 * the exception and is compared as it is written, so `1.10` is not `1.1`. Encrypted columns and enums keep Eloquent's
 * rule. A column the model does not hold, one a `select()` left out or a default of the database after a create, is
 * not compared, and neither is what the model holds beyond its row, a count for instance. A model that names its own
 * version is compared by that version, and by its columns where it does not hold what the version is read from.
 */
final readonly class EntityTag
{
    public function __construct(private Repository $config) {}

    /**
     * The tag of the model as the database holds it now.
     *
     * @param  bool  $lock  whether the row stays locked against every other change until the transaction ends
     * @return string|null the tag in quotes, or null for a model that was never saved or whose row is gone
     *
     * @throws RuntimeException where the application has no key to sign with
     */
    public function of(Model $model, bool $lock = false): ?string
    {
        if (! $model->exists) {
            return null;
        }

        $query = $model->newQueryWithoutScopes()->whereKey($model->getKey());

        if ($lock) {
            $query->lockForUpdate();
        }

        if ($model instanceof HasEntityVersion) {
            $fresh = $query->first();

            return $fresh instanceof HasEntityVersion ? $this->signed($model, [$this->keyOf($model), $fresh->entityVersion()]) : null;
        }

        $row = $query->toBase()->first();

        return $row === null ? null : $this->signed($model, $this->columns((array) $row));
    }

    /**
     * The tag of the model as the database holds it now, where the model still shows that row.
     *
     * @return string|null the tag in quotes, or null for a model that was never saved, whose row is gone, or that does
     *                     not show its row as it is now
     *
     * @throws RuntimeException where the application has no key to sign with
     */
    public function ofShown(Model $shown): ?string
    {
        if (! $shown->exists) {
            return null;
        }

        $query = $shown->newQueryWithoutScopes()->whereKey($shown->getKey());

        if ($shown instanceof HasEntityVersion) {
            $fresh = $query->first();

            if (! $fresh instanceof HasEntityVersion) {
                return null;
            }

            $version = $fresh->entityVersion();

            return $this->showsVersion($shown, $fresh, $version) ? $this->signed($shown, [$this->keyOf($shown), $version]) : null;
        }

        // A row that is gone has no columns, and a model holds none of those, so it shows nothing.
        $row = $this->columns((array) $query->toBase()->first());

        return $this->showsRow($shown, $row) ? $this->signed($shown, $row) : null;
    }

    /**
     * Whether the shown model is at the version of the fresh row, or, where it does not hold what that version is read
     * from, shows the columns of the row it does hold.
     */
    private function showsVersion(Model&HasEntityVersion $shown, Model $fresh, string $version): bool
    {
        // The version as the columns the shown model holds give it, read from their fresh values. Another one, or none
        // at all, means the version rests on a column the shown model lacks, and what the model names says nothing.
        $asHeld = $shown->newInstance([], true)->setRawAttributes(array_intersect_key($fresh->getRawOriginal(), $shown->getRawOriginal()));

        if ($this->versionOf($asHeld) !== $version) {
            return $this->showsRow($shown, $this->columns($fresh->getRawOriginal()));
        }

        return $this->versionOf($shown) === $version;
    }

    /** The version a model names, or null where it holds too little to name one. */
    private function versionOf(HasEntityVersion $model): ?string
    {
        try {
            return $model->entityVersion();
        } catch (MissingAttributeException|LazyLoadingViolationException|Error|ErrorException) {
            // Strict mode refuses a missing attribute and a relation loaded lazily, a typed version cannot return the
            // null that stands in for a missing value, and Laravel throws the warning over a missing array key.
            return null;
        }
    }

    /**
     * Whether every column of the row that the model holds has the row's value. A model that holds none of them, one
     * filled without a sync for instance, shows none.
     *
     * @param  array<array-key, mixed>  $row
     */
    private function showsRow(Model $shown, array $row): bool
    {
        $held = $this->columns(array_intersect_key($shown->getRawOriginal(), $row));
        $compared = $shown->newInstance([], true)->setRawAttributes($row, true)->setRawAttributes(array_replace($row, $held));

        return $held !== [] && array_all(array_keys($held), fn (int|string $column): bool => $this->showsColumn($compared, (string) $column, $held[$column], $row));
    }

    /**
     * Whether the value the model holds of a column shows the row's, by the rule of the column's cast.
     *
     * @param  Model  $compared  a model that holds the row as its original, and the held values over it
     * @param  mixed  $held  the value the model holds, of whatever type its driver or its application gave it
     * @param  array<array-key, mixed>  $row
     */
    private function showsColumn(Model $compared, string $column, mixed $held, array $row): bool
    {
        if ($this->holdsDocument($compared, $column)) {
            return $this->sameDocument($held, $row[$column]);
        }

        if ($compared->originalIsEquivalent($column)) {
            return true;
        }

        if ($this->holdsDay($compared, $column)) {
            return $this->sameDay($compared, $column, $row);
        }

        // A number has to match as the cast wrote it: another notation of it, 1.10 for 1.1, can be another value.
        return $this->castsByClass($compared, $column) && ! is_numeric($held) && $this->sameDocument($held, $row[$column]);
    }

    /**
     * Whether a cast reads the column as a date without a format, which keeps the day alone. Under a format of its own
     * the model keeps the time, and a resource can show it, so that column is compared as a whole.
     */
    private function holdsDay(Model $model, string $column): bool
    {
        return $model->hasCast($column, ['date', 'immutable_date']);
    }

    /**
     * Whether the held value of a date column and the row's show the same day, each read the way the model reads the
     * column. Only a cast without a format gets here: it keeps the day alone, so another time of the same day is the
     * same value and the answer carries the tag.
     *
     * @param  array<array-key, mixed>  $row
     */
    private function sameDay(Model $compared, string $column, array $row): bool
    {
        $held = $compared->getAttribute($column);
        $stored = $compared->newInstance([], true)->setRawAttributes($row)->getAttribute($column);

        return $held instanceof DateTimeInterface && $stored instanceof DateTimeInterface
            && $held->format('Y-m-d') === $stored->format('Y-m-d');
    }

    /**
     * Whether a class casts the column, a `Castable` or a caster of the application, so that its values may be texts of
     * a JSON document. An enum is no such class.
     */
    private function castsByClass(Model $model, string $column): bool
    {
        $cast = $model->getCasts()[$column] ?? null;

        if (! is_string($cast)) {
            return false;
        }

        $class = Str::before($cast, ':');

        return is_subclass_of($class, Castable::class)
            || is_subclass_of($class, CastsAttributes::class)
            || is_subclass_of($class, CastsInboundAttributes::class);
    }

    /** Whether a cast reads the column as a JSON document. An encrypted one is left to Eloquent's rule. */
    private function holdsDocument(Model $model, string $column): bool
    {
        if ($model->hasCast($column, ['array', 'json', 'json:unicode', 'object', 'collection'])) {
            return true;
        }

        // The two class casts may name a collection class or an item class after a colon.
        $cast = $model->getCasts()[$column] ?? null;

        return is_string($cast) && Str::startsWith($cast, [AsArrayObject::class, AsCollection::class]);
    }

    /**
     * Whether two values of a column are the same, or texts of the same JSON document. A text that cannot be decoded is
     * the same as no other.
     *
     * @param  mixed  $held  the value the model holds, of whatever type its driver or its application gave it
     * @param  mixed  $row  the value of the row, of whatever type its driver gave it
     */
    private function sameDocument(mixed $held, mixed $row): bool
    {
        if ($held === $row) {
            return true;
        }

        if (! is_string($held) || ! is_string($row)) {
            return false;
        }

        try {
            // Objects stay objects, so that an empty one is not an empty list.
            return $this->sameJsonValue(json_decode($held, flags: JSON_THROW_ON_ERROR), json_decode($row, flags: JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return false;
        }
    }

    /**
     * Whether two decoded JSON values are the same: the members of an object by their names in whatever order, the items
     * of a list by their positions, and everything else by `===`.
     *
     * @param  mixed  $held  any value `json_decode()` gives
     * @param  mixed  $row  any value `json_decode()` gives
     */
    private function sameJsonValue(mixed $held, mixed $row): bool
    {
        if ($held instanceof stdClass && $row instanceof stdClass) {
            return $this->sameMembers((array) $held, (array) $row);
        }

        if (is_array($held) && is_array($row)) {
            return $this->sameMembers($held, $row);
        }

        return $held === $row;
    }

    /**
     * Whether two objects or two lists hold the same number of members, and every name or position of the one has the
     * same JSON value in the other.
     *
     * @param  array<array-key, mixed>  $held
     * @param  array<array-key, mixed>  $row
     */
    private function sameMembers(array $held, array $row): bool
    {
        return count($held) === count($row)
            && array_all(array_keys($held), fn (int|string $name): bool => array_key_exists($name, $row) && $this->sameJsonValue($held[$name], $row[$name]));
    }

    /**
     * The columns of a row in the order of their names, a binary column that the driver hands over as a stream read
     * into its bytes, as PostgreSQL's does. A stream is read from its start, whether it was read before or not, and
     * left where it was. One that cannot be read back, a pipe for instance, stays a stream, which equals no value.
     *
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private function columns(array $row): array
    {
        ksort($row);

        foreach ($row as $column => $value) {
            if (is_resource($value) && stream_get_meta_data($value)['seekable']) {
                $position = ftell($value) ?: 0;
                $row[$column] = stream_get_contents($value, -1, 0);
                fseek($value, $position);
            }
        }

        return $row;
    }

    private function keyOf(Model $model): string
    {
        $key = $model->getKey();

        return is_scalar($key) ? (string) $key : '';
    }

    /**
     * The version signed with the application key under the model's table, in quotes as a strong entity tag.
     *
     * @param  array<array-key, mixed>  $version
     *
     * @throws RuntimeException where the application has no key to sign with
     */
    private function signed(Model $model, array $version): string
    {
        $key = $this->config->get('app.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Entity tags are signed with the application key, and app.key is empty.');
        }

        return '"'.substr(hash_hmac('sha256', serialize([$model->getTable(), $version]), $key), 0, 32).'"';
    }
}
