<?php

declare(strict_types=1);

namespace Pushery\HttpApi\Pagination;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * A list that pages with a cursor, as JSON:API clients page: `page[size]` items a page, `page[cursor]` for where the
 * page starts, and `links.next` and `links.prev` instead of page numbers.
 *
 * A request without `page[size]` gets `pagination.size` items. A size that is no whole number from one up to
 * `pagination.max_size`, and a cursor that is not one of the list's, are refused with `400` and the parameter in
 * `source.parameter`, never answered with a first page. The model's key is ordered by last, unless the query orders by
 * it already, so rows whose sort columns hold the same values are neither skipped nor repeated between two pages. The
 * links keep every other parameter of the request, the filters, the sorting and `page[size]` among them.
 *
 * A cursor comes from the client, so its values are read too. Checked are each column of the model's own table that has
 * a cast, and the model's timestamps, which count as `datetime` without one: a value that does not fit is refused
 * before the database is asked. A date or a time has to name a year and a month, and nothing relative such as `tomorrow`;
 * a month without a day counts as its first day, as PHP reads it.
 * A column without a cast, a UUID for instance, is read by the database, and its data exception, SQLSTATE class `22`,
 * or MySQL's error 1525 for a text that is no date, becomes the same refusal on a request that names a cursor. A
 * database that compares such a value by rules of its own, as SQLite and MySQL do, answers with a page.
 *
 * The pages come from Laravel's cursor paginator, which every Laravel application has: the component
 * `illuminate/pagination`.
 */
final readonly class CursorPages
{
    /** The parameter that names where a page starts. */
    public const string CURSOR = 'page[cursor]';

    /** The parameter that names how many items a page holds. */
    public const string SIZE = 'page[size]';

    /** The member of an encoded cursor that says which way it points. */
    private const string DIRECTION = '_pointsToNextItems';

    public function __construct(private Repository $config) {}

    /**
     * The page of the query the request asks for, ready for `JsonApiResource::collection()`.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  ordered by the list's sorting, if it has one
     * @return CursorPaginator<int, TModel>
     *
     * @throws InvalidPageParameter for a size or a cursor the list cannot take
     */
    public function of(Builder $query, Request $request): CursorPaginator
    {
        $size = $this->size($request);
        $model = $query->getModel();
        $columns = $this->orderColumns($query);

        if (! in_array($model->getQualifiedKeyName(), $columns, true) && ! in_array($model->getKeyName(), $columns, true)) {
            $query->orderBy($model->getQualifiedKeyName());
            $columns[] = $model->getQualifiedKeyName();
        }

        $cursor = $this->cursor($request, $model, $columns);

        try {
            $page = $query->cursorPaginate($size, ['*'], self::CURSOR, $cursor);
        } catch (QueryException $exception) {
            // Class 22 is a data exception: the server could not read a value as its column, or it is out of range.
            // MySQL reports a text that is no date under the general class HY000, so its error number 1525 names it.
            if ($cursor !== null && (str_starts_with((string) $exception->getCode(), '22')
                || (($exception->errorInfo[1] ?? null) === 1525 && $model->getConnection()->getDriverName() === 'mysql'))) {
                throw InvalidPageParameter::cursor();
            }

            throw $exception;
        }

        return $page->appends(Arr::except($request->query->all(), ['page.cursor']));
    }

    /**
     * The size the request asks for, or `pagination.size` where it names none, never more than `pagination.max_size`.
     *
     * @throws InvalidPageParameter for a size that is no whole number from one up to the largest
     */
    private function size(Request $request): int
    {
        $size = $request->input('page.size');
        $largest = $this->positive('max_size', 100);

        if ($size === null) {
            return min($this->positive('size', 20), $largest);
        }

        if (! is_string($size) || preg_match('/^[0-9]+$/D', $size) !== 1 || (int) $size < 1 || (int) $size > $largest) {
            throw InvalidPageParameter::size($largest);
        }

        return (int) $size;
    }

    /**
     * The cursor the request names, checked against the list before Laravel reads it: an encoded object with the
     * direction it points in and, for each column the list is ordered by and for nothing else, a plain value that fits
     * the column, or null.
     *
     * @param  list<string>  $columns  the columns the list is ordered by
     *
     * @throws InvalidPageParameter for a cursor that is not one of the list's
     */
    private function cursor(Request $request, Model $model, array $columns): ?string
    {
        $encoded = $request->input('page.cursor');

        if ($encoded === null) {
            return null;
        }

        $parameters = is_string($encoded) ? json_decode(base64_decode(strtr($encoded, '-_', '+/')), true) : null;

        if (! is_array($parameters) || ! is_bool($parameters[self::DIRECTION] ?? null)) {
            throw InvalidPageParameter::cursor();
        }

        unset($parameters[self::DIRECTION]);
        $named = array_keys($parameters);
        sort($named);
        sort($columns);

        if ($named !== $columns) {
            throw InvalidPageParameter::cursor();
        }

        foreach ($parameters as $column => $value) {
            if ($value !== null && (! is_scalar($value) || ! $this->fits($value, $this->cast($model, (string) $column)))) {
                throw InvalidPageParameter::cursor();
            }
        }

        return $encoded;
    }

    /**
     * The cast the model names for a column of its own table, with or without the table before it. A timestamp of the
     * model without a cast of its own counts as `datetime`. Any other column without a cast gives an empty string.
     */
    private function cast(Model $model, string $column): string
    {
        $name = Str::chopStart($column, $model->getTable().'.');

        return $model->getCasts()[$name] ?? (in_array($name, $model->getDates(), true) ? 'datetime' : '');
    }

    /**
     * Whether a value of a cursor can be one of a column with this cast. A cast that names no kind of value the list
     * knows, a class for instance, takes every value.
     */
    private function fits(bool|int|float|string $value, string $cast): bool
    {
        // `decimal:2` and `datetime:Y-m-d` name their kind before the colon.
        return match (strtolower(trim(Str::before($cast, ':')))) {
            'int', 'integer', 'timestamp' => is_int($value) || (is_string($value) && preg_match('/^[+-]?[0-9]+$/D', $value) === 1),
            'float', 'real', 'double', 'decimal' => is_numeric($value),
            'bool', 'boolean' => in_array($value, [true, false, 0, 1, 'true', 'false', '0', '1'], true),
            'date', 'datetime', 'immutable_date', 'immutable_datetime' => is_string($value) && $this->namesADay($value),
            default => true,
        };
    }

    /**
     * Whether a text names a year and a month that the calendar has, and nothing relative to another day. A month
     * without a day is its first day, as PHP reads it. An empty text and `tomorrow` are dates to PHP as well, but which
     * day they mean depends on when they are read.
     */
    private function namesADay(string $value): bool
    {
        $date = date_parse($value);

        return $date['year'] !== false && $date['month'] !== false && $date['day'] !== false
            && $date['error_count'] === 0 && $date['warning_count'] === 0 && ! isset($date['relative']);
    }

    /**
     * The columns the query is ordered by, as Laravel names them in a cursor.
     *
     * @param  Builder<covariant Model>  $query
     * @return list<string>
     */
    private function orderColumns(Builder $query): array
    {
        $columns = [];

        foreach ($query->getQuery()->orders ?? [] as $order) {
            if (is_array($order) && is_string($order['column'] ?? null)) {
                $columns[] = $order['column'];
            }
        }

        return $columns;
    }

    /** A positive whole number from the pagination settings, or the shipped value where the setting is none. */
    private function positive(string $key, int $shipped): int
    {
        $value = $this->config->get('http-api.pagination.'.$key);

        return is_int($value) && $value >= 1 ? $value : $shipped;
    }
}
