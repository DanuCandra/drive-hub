<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Evidence records are append-only through Eloquent; corrections use a new record.
 */
abstract class RecordedModel extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected static function booted(): void
    {
        static::updating(static function (Model $model): never {
            throw new LogicException('Recorded evidence cannot be updated; append a correction instead.');
        });

        static::deleting(static function (Model $model): never {
            throw new LogicException('Recorded evidence cannot be deleted.');
        });
    }
}
