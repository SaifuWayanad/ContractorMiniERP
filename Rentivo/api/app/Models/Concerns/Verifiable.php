<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A posted document that someone can check and mark verified, recording who did it and when.
 * Verification is only a flag: the document stays POSTED for stock, billing and reports.
 */
trait Verifiable
{
    public function initializeVerifiable(): void
    {
        $this->mergeFillable(['is_verified', 'verified_by', 'verified_at']);
        $this->mergeCasts(['is_verified' => 'boolean', 'verified_at' => 'datetime']);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function markVerified(User $user): void
    {
        $this->update(['is_verified' => true, 'verified_by' => $user->id, 'verified_at' => now()]);
    }

    public function clearVerification(): void
    {
        $this->update(['is_verified' => false, 'verified_by' => null, 'verified_at' => null]);
    }
}
