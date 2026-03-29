<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FlowLogosIngestCursor extends Model
{
    protected $table = 'flowlogos_ingest_cursors';

    protected $guarded = [];

    public $timestamps = false;
}
