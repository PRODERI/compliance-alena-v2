<?php

namespace App\Models;

use App\Enums\CompanyIdentificationType;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['identification_type', 'nit', 'name', 'email', 'phone', 'address', 'country', 'city', 'billing_time', 'payment_days', 'contract', 'is_active'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'identification_type' => CompanyIdentificationType::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<CompanyService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(CompanyService::class);
    }

    /**
     * Oficiales de cumplimiento asignados a la empresa.
     *
     * @return BelongsToMany<User, $this>
     */
    public function complianceOfficers(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
