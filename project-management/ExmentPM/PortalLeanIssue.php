<?php

namespace App\Plugins\ExmentPM;

/**
 * An issue of the project page's list, read as a row of the base query rather than as an
 * Eloquent model: making 5,000 models and casting each one's value cost about
 * 150 ms of the first opening of a big project, and the page reads only a few things of each
 * issue.
 *
 * - value: the json decoded once, as the json cast of the model does (json_decode to arrays).
 * - id: an int, as the model's cast.
 * - any other attribute: read through one model kept for it (the same casts as the model:
 *   the times are Carbon, as before).
 * - a method of the model (anything else the page might ask of an issue): the model itself,
 *   made the first time it is asked for.
 *
 * For a table whose values are the json column, or (Exment 8.0) the JSON copy of a table with typed
 * columns; on a table without the copy the value is put together from the typed columns as Exment
 * does (the reader): see PmPortalController::payloadIssues().
 */
final class PortalLeanIssue
{
    /** @var array<string, mixed> the row as the database gave it */
    protected $attributes;

    /** @var \Illuminate\Database\Eloquent\Model the model the attributes are read through */
    protected $proto;

    /** @var array<string, mixed>|null */
    protected $decoded;

    /** @var bool */
    protected $isDecoded = false;

    /** @var \Illuminate\Database\Eloquent\Model|null */
    protected $model;

    /** @var (callable(array<string, mixed>): mixed)|null how the value is read from the row; null: the json decoded */
    protected $reader;

    /**
     * @param array<string, mixed> $attributes
     * @param (callable(array<string, mixed>): mixed)|null $reader
     */
    public function __construct(array $attributes, \Illuminate\Database\Eloquent\Model $proto, ?callable $reader = null)
    {
        $this->attributes = $attributes;
        $this->proto = $proto;
        $this->reader = $reader;
    }

    /**
     * The rows of a query, light: the query keeps its select and its scopes.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param (callable(array<string, mixed>): mixed)|null $reader how the value is read from a row (a table
     *     without the JSON copy, Exment 8.0: from its typed columns); null: the json decoded
     */
    public static function fromQuery($query, ?callable $reader = null): \Illuminate\Support\Collection
    {
        $proto = $query->getModel()->newInstance([], true);
        return $query->toBase()->get()->map(function ($row) use ($proto, $reader) {
            return new self((array) $row, $proto, $reader);
        })->values();
    }

    /** @return array<string, mixed> */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * @param string $name
     * @return mixed
     */
    public function __get($name)
    {
        if ($name === 'value') {
            if (!$this->isDecoded) {
                $raw = $this->attributes['value'] ?? null;
                $this->decoded = $this->reader !== null ? ($this->reader)($this->attributes)
                    : (is_string($raw) ? json_decode($raw, true) : $raw);
                $this->isDecoded = true;
            }
            return $this->decoded;
        }
        if ($name === 'id') {
            return isset($this->attributes['id']) ? intval($this->attributes['id']) : null;
        }
        if (!array_key_exists($name, $this->attributes)) {
            return $this->model()->{$name};
        }
        $this->proto->setRawAttributes($this->attributes);
        return $this->proto->getAttribute($name);
    }

    /**
     * @param string $name
     */
    public function __isset($name): bool
    {
        if ($name === 'value' || array_key_exists($name, $this->attributes)) {
            return $this->__get($name) !== null;
        }
        return isset($this->model()->{$name});
    }

    /**
     * @param string $name
     * @param array<int, mixed> $arguments
     * @return mixed
     */
    public function __call($name, $arguments)
    {
        return $this->model()->{$name}(...$arguments);
    }

    /** The model of the row, made once (for what the light row does not answer itself). */
    public function model(): \Illuminate\Database\Eloquent\Model
    {
        if ($this->model === null) {
            $this->model = $this->proto->newFromBuilder($this->attributes);
        }
        return $this->model;
    }
}
