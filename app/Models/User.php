<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Nutrition\Child;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    /** All Spatie roles and permissions in this application belong to the admin guard. */
    protected $guard_name = 'admin';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'is_active',
        'otp',
        'otp_expires_at',
        'coins_balance',
        'dob',
        'gender',
        'bio',
        'refund_payout_method',
        'refund_upi_id',
        'refund_bank_account_name',
        'refund_bank_name',
        'refund_bank_account_number',
        'refund_bank_ifsc',
        'refund_details_updated_at',
        'avatar',
        'google_id',
        'google_avatar',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_last_used_step',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
        'otp',
        'otp_expires_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_used_step',
        'refund_bank_account_number',
        'refund_upi_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'otp_expires_at' => 'datetime',
            'coins_balance' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
            'refund_upi_id' => 'encrypted',
            'refund_bank_account_number' => 'encrypted',
            'refund_details_updated_at' => 'datetime',
        ];
    }

    public function customerAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function coinTransactions(): HasMany
    {
        return $this->hasMany(CoinTransaction::class);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function blogPosts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'author_id');
    }

    public function assignedLeads(): HasMany
    {
        return $this->hasMany(ContactLead::class, 'assigned_to');
    }

    public function assignedNutritionLeads(): HasMany
    {
        return $this->hasMany(NutritionLead::class, 'assigned_to');
    }

    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function dietSubscriptions(): HasMany
    {
        return $this->hasMany(DietSubscription::class);
    }

    public function productSubscriptions(): HasMany
    {
        return $this->hasMany(ProductSubscription::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(Child::class);
    }

    public static function isPlaceholderCustomerName(?string $name): bool
    {
        $trimmed = trim((string) $name);

        return $trimmed === ''
            || strcasecmp($trimmed, 'Customer') === 0
            || preg_match('/^Customer\s*\d{4}$/i', $trimmed) === 1;
    }

    public function hasPlaceholderName(): bool
    {
        return self::isPlaceholderCustomerName($this->name);
    }

    /**
     * Replaces OTP-generated placeholder names like "Customer 1234" once the customer supplies a real name.
     */
    public function syncNameFromInput(?string $candidateName): bool
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', (string) $candidateName));
        if ($clean === '' || mb_strlen($clean) < 2 || self::isPlaceholderCustomerName($clean)) {
            return false;
        }

        if (! $this->hasPlaceholderName()) {
            return false;
        }

        return $this->forceFill(['name' => mb_substr($clean, 0, 255)])->save();
    }

    public function hasPlaceholderEmail(): bool
    {
        $email = strtolower(trim((string) $this->email));
        if ($email === '') {
            return true;
        }

        if ($this->role === 'admin') {
            return false;
        }

        return (bool) preg_match('/^\d{6,}@nutribuddy\.com$/', $email)
            || (bool) preg_match('/^customer[._-]?\d+@nutribuddy\.com$/', $email);
    }

    /**
     * Populates an empty or phone-OTP placeholder email on a customer account
     * without overwriting a real email or colliding with another account's email.
     */
    public function syncEmailIfEmpty(?string $candidateEmail): bool
    {
        if (! $this->hasPlaceholderEmail()) {
            return false;
        }

        $clean = strtolower(trim((string) $candidateEmail));
        if ($clean === '' || ! filter_var($clean, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $existsElsewhere = self::query()
            ->where('id', '!=', $this->id)
            ->whereRaw('LOWER(email) = ?', [$clean])
            ->exists();

        if ($existsElsewhere) {
            return false;
        }

        return $this->forceFill(['email' => mb_substr($clean, 0, 255)])->save();
    }

    public function hasRefundPayoutDetails(): bool
    {
        return match ($this->refund_payout_method) {
            'upi' => filled($this->refund_upi_id),
            'bank' => filled($this->refund_bank_account_number)
                && filled($this->refund_bank_ifsc)
                && filled($this->refund_bank_account_name),
            default => false,
        };
    }

    public function maskedRefundPayoutSummary(): ?string
    {
        if ($this->refund_payout_method === 'upi' && filled($this->refund_upi_id)) {
            $upi = (string) $this->refund_upi_id;
            [$handle, $domain] = array_pad(explode('@', $upi, 2), 2, '');
            $maskedHandle = mb_strlen($handle) > 3
                ? mb_substr($handle, 0, 2) . str_repeat('*', max(2, mb_strlen($handle) - 3)) . mb_substr($handle, -1)
                : $handle;

            return 'UPI: ' . $maskedHandle . ($domain !== '' ? '@' . $domain : '');
        }

        if ($this->refund_payout_method === 'bank' && filled($this->refund_bank_account_number)) {
            $acct = preg_replace('/\s+/', '', (string) $this->refund_bank_account_number);
            $last4 = mb_strlen($acct) > 4 ? mb_substr($acct, -4) : $acct;

            return trim(($this->refund_bank_name ?: 'Bank') . ' · A/C ••••' . $last4 . ' (' . $this->refund_bank_ifsc . ')');
        }

        return null;
    }

    public function fullRefundPayoutSnapshot(): ?array
    {
        if (! $this->hasRefundPayoutDetails()) {
            return null;
        }

        if ($this->refund_payout_method === 'upi') {
            return [
                'method' => 'upi',
                'upi_id' => $this->refund_upi_id,
                'summary' => $this->maskedRefundPayoutSummary(),
            ];
        }

        return [
            'method' => 'bank',
            'account_name' => $this->refund_bank_account_name,
            'bank_name' => $this->refund_bank_name,
            'account_number' => $this->refund_bank_account_number,
            'ifsc' => $this->refund_bank_ifsc,
            'summary' => $this->maskedRefundPayoutSummary(),
        ];
    }
}
