<?php

namespace App\Services\Storefront;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Updates profile fields and safely replaces an optional avatar. */
class UserProfileService
{
    /** @param array<string, mixed> $data */
    public function update(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        $attributes = [
            'name' => trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')),
            'phone' => $data['phone'] ?? null,
            'dob' => $data['dob'] ?? null,
            'gender' => $data['gender'] ?? null,
            'bio' => $data['bio'] ?? null,
        ];
        if (! $user->email && ! empty($data['email'])) {
            $attributes['email'] = trim((string) $data['email']);
        }
        $newAvatar = $avatar?->store('avatars', 'public');
        $previousAvatar = $user->avatar;
        if ($newAvatar) {
            $attributes['avatar'] = $newAvatar;
        }

        try {
            DB::transaction(function () use ($user, $attributes): void {
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $lockedUser->update($attributes);
            });
        } catch (Throwable $exception) {
            if ($newAvatar) {
                Storage::disk('public')->delete($newAvatar);
            }
            throw $exception;
        }

        $user->refresh();
        if ($newAvatar && $previousAvatar) {
            Storage::disk('public')->delete($previousAvatar);
        }

        return $user;
    }

    /** @param array<string, mixed> $data */
    public function updateRefundPayout(User $user, array $data): User
    {
        $method = (string) ($data['refund_payout_method'] ?? 'upi');

        DB::transaction(function () use ($user, $method, $data): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($method === 'upi') {
                $lockedUser->update([
                    'refund_payout_method' => 'upi',
                    'refund_upi_id' => $data['refund_upi_id'],
                    'refund_details_updated_at' => now(),
                ]);

                return;
            }

            $accountNumber = ! empty($data['refund_bank_account_number'])
                ? $data['refund_bank_account_number']
                : $lockedUser->refund_bank_account_number;

            $lockedUser->update([
                'refund_payout_method' => 'bank',
                'refund_bank_account_name' => $data['refund_bank_account_name'],
                'refund_bank_name' => $data['refund_bank_name'],
                'refund_bank_account_number' => $accountNumber,
                'refund_bank_ifsc' => strtoupper((string) $data['refund_bank_ifsc']),
                'refund_details_updated_at' => now(),
            ]);
        });

        return $user->refresh();
    }
}
