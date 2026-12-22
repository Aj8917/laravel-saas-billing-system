<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{

    protected $fillable = [
        'business_name',
    ];
    protected $casts = [
        'last_invoice_reset_at' => 'datetime',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }
    public function CompanyDetails()
    {
        return $this->hasOne(CompanyDetail::class);
    }
    public function subscription()
    {
        return $this->hasOne(Subscriptions::class, 'tenant_id', 'id')
            ->latestOfMany('id');
    }
    public function tenantUserAccess()
    {
        return $this->hasMany(TenantUserAccess::class, 'tenant_id', 'id');
    }
    public function activeSubVendors()
    {
        return $this->hasMany(User::class, 'tenant_id', 'id')
            ->where('role_id', 3)
            ->whereHas('tenantUserAccess', function ($query) {
                $query->whereIn('status', ['active', 'suspended']);
            })
            ->with([
                'tenantUserAccess' => function ($query) {
                    $query->whereIn('status', ['active', 'suspended']);
                }
            ]);
    }
    public function toArray()
    {
        return [
            'business_name' => $this->business_name,
            'address' => $this->companyDetails?->address,//nullsafe
            'taxType' => $this->companyDetails?->taxType,
            'taxPercentage' => $this->companyDetails?->taxPercentage,
            'gstin' => $this->companyDetails?->gstin,
            'pan' => $this->companyDetails?->pan,
            'pincode' => $this->companyDetails?->pincode,
            'subVendors' => $this->activeSubVendors
                ->map(fn($user) => [
                    'id'=>encrypt($user->id),
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->tenantUserAccess->status
                ])
                ->values(),

        ];
    }
}
