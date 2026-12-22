<?php

namespace Larafire\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Larafire\Support\Tenancy;

/**
 * A firewall table with a tenant_id (see Tenancy). With a current tenant, queries see the tenant's
 * rows, plus the shared rows (tenant_id null) when the model sets $tenantSeesShared; new rows get
 * the tenant's id unless one (or null) was set explicitly.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('larafire_tenant', static function (Builder $query): void {
            $tenant = Tenancy::current();

            if ($tenant === null || ! Tenancy::appliesTo($query->getModel())) {
                return;
            }

            $column = $query->getModel()->qualifyColumn('tenant_id');

            if (static::$tenantSeesShared) {
                $query->where(static fn (Builder $q) => $q->whereNull($column)->orWhere($column, $tenant));
            } else {
                $query->where($column, $tenant);
            }
        });

        static::creating(static function ($model): void {
            if (array_key_exists('tenant_id', $model->getAttributes()) || ! Tenancy::appliesTo($model)) {
                return;
            }

            $tenant = Tenancy::current();

            if ($tenant !== null) {
                $model->setAttribute('tenant_id', $tenant);
            }
        });
    }

    /**
     * The rows that apply to live traffic: a tenant's request gets the shared rows plus its own (the
     * global scope); a request without a tenant only the shared rows, never a tenant's.
     */
    public function scopeForTraffic(Builder $query): Builder
    {
        if (Tenancy::current() === null && Tenancy::appliesTo($query->getModel())) {
            $query->whereNull($query->getModel()->qualifyColumn('tenant_id'));
        }

        return $query;
    }

    /**
     * Every tenant's rows (the central view, reports across tenants).
     */
    public function scopeAllTenants(Builder $query): Builder
    {
        return $query->withoutGlobalScope('larafire_tenant');
    }
}
