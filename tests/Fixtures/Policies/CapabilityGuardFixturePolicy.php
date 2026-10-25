<?php

namespace Tests\Fixtures\Policies;

use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\TenantContext;
use Tests\Feature\Authorization\PolicyCapabilityGuardTest;

/**
 * Kontrol positif {@see PolicyCapabilityGuardTest} (checkpoint 6.1, G-214).
 *
 * BUKAN Policy sungguhan dan tidak terdaftar di mana pun: berkas ini hanya diumpankan ke
 * pemindai supaya terbukti pemindai MENEMUKAN pelanggaran, bukan sekadar tidak menemukan apa pun.
 * Tiap baris bertanda `// penanda:x`; test mencari nomor barisnya lewat penanda itu.
 *
 * Contoh komentar yang tidak boleh terpindai: 'asset.bogus-comment'
 */
class CapabilityGuardFixturePolicy
{
    public const CODE = 'asset.konstanta-salah'; // penanda:f

    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected TenantContext $context,
    ) {}

    public function validSingleQuote(User $user): bool
    {
        return $this->abilityResolver->has($user, 'asset.view'); // penanda:a
    }

    public function misspelled(User $user): bool
    {
        return $this->abilityResolver->has($user, 'asset.vew'); // penanda:b
    }

    public function validOtherVariable(User $actor): bool
    {
        return $this->abilityResolver->has($actor, 'asset.manage'); // penanda:c
    }

    public function dynamicConcatenation(User $user, string $suffix): bool
    {
        return $this->abilityResolver->has($user, 'asset.'.$suffix); // penanda:d
    }

    public function dynamicInterpolation(User $user, string $suffix): bool
    {
        return $this->abilityResolver->has($user, "asset.{$suffix}"); // penanda:e
    }

    public function wrongCase(User $user): bool
    {
        return $this->abilityResolver->has($user, 'Asset.View'); // penanda:g
    }

    public function wrongSeparator(User $user): bool
    {
        return $this->abilityResolver->has($user, 'asset.loan_record'); // penanda:h
    }

    public function contextWithoutArguments(): bool
    {
        return $this->context->has(); // penanda:i
    }

    public function otherMethodName(User $user): bool
    {
        // 'asset.bogus-comment' di komentar baris tidak boleh terpindai.
        return $this->hasAbility($user, 'asset.bogus-method'); // penanda:j
    }

    public function hasAbility(User $user, string $code): bool
    {
        return $user->exists && $code !== '';
    }
}
