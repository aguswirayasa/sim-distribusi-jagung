<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Gives a model a human-readable code such as ORD-2612-0001: a prefix, the
 * year and month (YYMM, app timezone) and a sequence that restarts every month.
 *
 * The model declares `public const CODE_PREFIX = 'ORD';` and a unique `code`
 * column. The code is filled in on `creating` when it is empty.
 *
 * The next number is read with lockForUpdate(). Inside a transaction (the
 * services always open one) MySQL holds a next-key lock on the last code of
 * the month, so two concurrent inserts for the same month queue up instead of
 * picking the same number. The unique index is the final guard.
 */
trait HasCode
{
    public static function bootHasCode(): void
    {
        static::creating(function (Model $model) {
            if (blank($model->getAttribute('code'))) {
                $model->setAttribute('code', static::nextCode($model->getAttribute('created_at')));
            }
        });
    }

    public static function nextCode(?CarbonInterface $at = null): string
    {
        $prefix = static::CODE_PREFIX.'-'.($at ?? now())->format('ym').'-';

        $last = static::query()
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->lockForUpdate()
            ->value('code');

        $next = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
