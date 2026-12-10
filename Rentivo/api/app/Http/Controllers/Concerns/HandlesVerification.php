<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Concerns\Verifiable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * Verify / revoke endpoints shared by dispatches, returns and receipts.
 */
trait HandlesVerification
{
    /**
     * @param  Model&Verifiable  $document
     */
    protected function verifyDocument(Model $document, User $user, string $noun): JsonResponse
    {
        if (! $user->canVerify()) {
            return response()->json(['message' => 'You do not have permission to verify.'], 403);
        }
        if ($document->status !== 'POSTED') {
            return response()->json(['message' => "Only a posted {$noun} can be verified."], 422);
        }
        if ($document->is_verified) {
            return response()->json(['message' => "This {$noun} is already verified."], 422);
        }

        $document->markVerified($user);

        return response()->json($document->fresh()->load('verifiedBy:id,name'));
    }

    /**
     * @param  Model&Verifiable  $document
     */
    protected function unverifyDocument(Model $document, User $user, string $noun): JsonResponse
    {
        if (! $user->canVerify()) {
            return response()->json(['message' => 'You do not have permission to revoke a verification.'], 403);
        }
        if (! $document->is_verified) {
            return response()->json(['message' => "This {$noun} is not verified."], 422);
        }

        $document->clearVerification();

        return response()->json($document->fresh());
    }
}
