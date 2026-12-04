<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Lunar\Models\Order;

/**
 * A parcel handed to the carrier. Lunar has no shipment model.
 *
 * `status` is the state stored in the shop; `scenario` tells the DHL mock
 * driver (step 5) which tracking events to produce for this parcel.
 *
 * @property int $id
 * @property int $order_id
 * @property string $carrier
 * @property string $tracking_number
 * @property string $status
 * @property string $scenario
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property \ArrayObject<string, mixed>|null $meta
 */
class Shipment extends Model
{
    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_EXCEPTION = 'exception';

    public const STATUS_RETURNED = 'returned';

    public const SCENARIO_ON_TIME = 'on_time';

    public const SCENARIO_DELAYED = 'delayed';

    public const SCENARIO_LOST = 'lost';

    public const SCENARIO_NOT_RECEIVED = 'not_received';

    public const SCENARIO_RETURN = 'return';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'meta' => AsArrayObject::class,
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
