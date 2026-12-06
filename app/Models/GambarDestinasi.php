<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['destinasi_id', 'path', 'urutan', 'is_sampul'])]
class GambarDestinasi extends Model
{
    protected $table = 'gambar_destinasi';

    protected function casts(): array
    {
        return ['is_sampul' => 'boolean'];
    }

    /** @return BelongsTo<Destinasi, $this> */
    public function destinasi(): BelongsTo
    {
        return $this->belongsTo(Destinasi::class, 'destinasi_id');
    }

    /** Path bisa berupa URL penuh (data demo) atau path di disk 'public' (hasil upload). */
    public function url(): string
    {
        return str_starts_with($this->path, 'http')
            ? $this->path
            : asset('storage/'.ltrim($this->path, '/'));
    }
}