<?php

namespace App\Shop\Catalog;

use Illuminate\Support\Carbon;
use Lunar\Models\ProductVariant;

/**
 * Stock status of a variant as shown in the storefront.
 */
final readonly class Availability
{
    public const IN_STOCK = 'in_stock';

    public const LOW_STOCK = 'low_stock';

    public const PREORDER = 'preorder';

    public const BACKORDER = 'backorder';

    public const SOLD_OUT = 'sold_out';

    /** Show "only X left" from this stock level down. */
    public const LOW_STOCK_THRESHOLD = 3;

    /** Order of preference when summarising several variants. */
    private const RANK = [self::IN_STOCK => 0, self::LOW_STOCK => 1, self::PREORDER => 2, self::BACKORDER => 3, self::SOLD_OUT => 4];

    public function __construct(
        public string $status,
        public int $stock = 0,
        public ?Carbon $availableFrom = null,
    ) {}

    public static function of(ProductVariant $variant): self
    {
        $stock = (int) $variant->stock;

        if ($stock > self::LOW_STOCK_THRESHOLD) {
            return new self(self::IN_STOCK, $stock);
        }

        if ($stock > 0) {
            return new self(self::LOW_STOCK, $stock);
        }

        $availableFrom = $variant->translateAttribute('available_from');
        if (is_string($availableFrom) && $availableFrom !== '') {
            return new self(self::PREORDER, 0, Carbon::parse($availableFrom));
        }

        $purchasable = (string) $variant->purchasable;
        if ($purchasable === 'always' || ($purchasable === 'in_stock_or_on_backorder' && (int) $variant->backorder > 0)) {
            return new self(self::BACKORDER);
        }

        return new self(self::SOLD_OUT);
    }

    /**
     * Best availability of several variants.
     *
     * @param  iterable<ProductVariant>  $variants
     */
    public static function best(iterable $variants): self
    {
        $best = new self(self::SOLD_OUT);

        foreach ($variants as $variant) {
            $availability = self::of($variant);
            if (self::RANK[$availability->status] < self::RANK[$best->status]) {
                $best = $availability;
            }
        }

        return $best;
    }

    public function label(): string
    {
        return match ($this->status) {
            self::IN_STOCK => __('In stock, ships in 1–2 working days'),
            self::LOW_STOCK => __('Only :count left', ['count' => $this->stock]),
            self::PREORDER => __('Pre-order, available from :date', ['date' => $this->availableFrom?->locale(app()->getLocale())->isoFormat('LL') ?? '']),
            self::BACKORDER => __('Back-ordered, ships in 2–3 weeks'),
            default => __('Sold out'),
        };
    }

    /**
     * Help page anchor that explains this status (versand#...).
     */
    public function helpAnchor(): ?string
    {
        return match ($this->status) {
            self::PREORDER => 'vorbestellungen',
            self::BACKORDER => 'nachlieferbar',
            default => null,
        };
    }

    public function schemaOrg(): string
    {
        return match ($this->status) {
            self::IN_STOCK, self::LOW_STOCK => 'https://schema.org/InStock',
            self::PREORDER => 'https://schema.org/PreOrder',
            self::BACKORDER => 'https://schema.org/BackOrder',
            default => 'https://schema.org/OutOfStock',
        };
    }

    public function isAvailable(): bool
    {
        return $this->status !== self::SOLD_OUT;
    }
}
