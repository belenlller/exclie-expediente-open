<?php

namespace Tests\Support;

use Illuminate\Support\LazyCollection;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\Engine;

/**
 * Motor de Scout falso para pruebas: devuelve los ids que se le indiquen por modelo, SIN filtrar
 * por organización ni visibilidad (el peor caso de lo que puede regresar Meilisearch).
 * Registro: app(EngineManager::class)->extend('fake-keys', fn () => new FakeKeysScoutEngine);
 */
class FakeKeysScoutEngine extends Engine
{
    /** @var array<class-string, array<int, int>> */
    public static array $keys = [];

    public function update($models) {}

    public function delete($models) {}

    public function search(Builder $builder)
    {
        return self::$keys[get_class($builder->model)] ?? [];
    }

    public function paginate(Builder $builder, $perPage, $page)
    {
        return $this->search($builder);
    }

    public function mapIds($results)
    {
        return collect($results);
    }

    public function map(Builder $builder, $results, $model)
    {
        return $model->newCollection();
    }

    public function lazyMap(Builder $builder, $results, $model)
    {
        return LazyCollection::make();
    }

    public function getTotalCount($results)
    {
        return count($results);
    }

    public function flush($model) {}

    public function createIndex($name, array $options = []) {}

    public function deleteIndex($name) {}
}
