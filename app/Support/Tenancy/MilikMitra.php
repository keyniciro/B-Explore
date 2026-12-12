<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;

/**
 * Selama MitraContext terisi, query model ini otomatis dibatasi ke mitra tersebut.
 * Context kosong (wisatawan, admin, seeder) = tidak ada filter.
 */
trait MilikMitra
{
    protected static function bootMilikMitra(): void
    {
        /** @disregard P1013 method ini berasal dari Model yang memakai trait */
        static::addGlobalScope('mitra', function (Builder $query): void {
            $id = app(MitraContext::class)->idOrNull();

            if ($id !== null) {
                $query->where($query->getModel()->qualifyColumn('tenant_id'), $id);
            }
        });
    }
}