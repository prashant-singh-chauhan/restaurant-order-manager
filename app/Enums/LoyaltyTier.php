<?php

namespace App\Enums;

/**
 * Loyalty tiers, earned by lifetime points (never demoted by spending). Tier is
 * derived from lifetime_points so redeeming the balance can't drop a guest a tier.
 */
enum LoyaltyTier: string
{
    case Bronze = 'bronze';
    case Silver = 'silver';
    case Gold = 'gold';

    /** Lifetime-points needed to reach this tier. */
    public function threshold(): int
    {
        return match ($this) {
            self::Bronze => 0,
            self::Silver => 1000,
            self::Gold => 5000,
        };
    }

    public static function forLifetimePoints(int $lifetime): self
    {
        return match (true) {
            $lifetime >= self::Gold->threshold() => self::Gold,
            $lifetime >= self::Silver->threshold() => self::Silver,
            default => self::Bronze,
        };
    }

    /** The next tier up, or null at the top. */
    public function next(): ?self
    {
        return match ($this) {
            self::Bronze => self::Silver,
            self::Silver => self::Gold,
            self::Gold => null,
        };
    }
}
