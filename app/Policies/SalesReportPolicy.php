<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\SalesReport;
use App\Models\User;

/**
 * Sales reports contain customer details, so they are for admins only.
 */
class SalesReportPolicy
{
    /**
     * Determine whether the user can list sales reports.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    /**
     * Determine whether the user can see and download the report.
     */
    public function view(User $user, SalesReport $salesReport): bool
    {
        return $user->role === UserRole::Admin;
    }

    /**
     * Determine whether the user can request a new report.
     */
    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
