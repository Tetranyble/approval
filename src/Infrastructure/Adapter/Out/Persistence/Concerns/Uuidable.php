<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns;

use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Application\Identity\PublicUuid;

trait Uuidable
{
    public function initializeUuidable(): void
    {
        // This package's models use $guarded = ['id'] and an empty $fillable.
        // Calling mergeFillable in that case would make ONLY uuid mass-assignable.
        // Add uuid to explicit allowlists, but preserve guarded-model behavior.
        if ($this->getFillable() !== []) {
            $this->mergeFillable(['uuid']);
        }
    }

    protected static function bootUuidable(): void
    {
        static::creating(function (Model $model): void {
            $uuid = $model->getAttribute('uuid') ?? (string) str()->ulid();
            PublicUuid::validate($uuid);
            $model->setAttribute('uuid', $uuid);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('uuid')) {
                PublicUuid::validate($model->getAttribute('uuid'));
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
