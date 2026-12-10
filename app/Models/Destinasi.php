<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data global (tanpa tenant_id), dibuat admin bersamaan dengan persetujuan mitra. */
class Destinasi extends Model
{
    protected $table = 'destinasi';
}
