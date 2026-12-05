<?php

namespace App\Shop\Orders;

use App\Models\Shipment;
use Illuminate\Support\Carbon;
use Krivbass3d\SupportCopilot\Orders\ShipmentSummary;
use Krivbass3d\SupportCopilot\Orders\TrackingEvent;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;

/**
 * DHL mock: a deterministic event history built from the parcel's stored
 * dates and demo scenario (on time, delayed, lost, "not received", return).
 * No external API; events in the future are not shown.
 */
final class DemoDhlTracking implements TrackingProvider
{
    public function events(ShipmentSummary $shipment): array
    {
        $shippedAt = $this->date($shipment->internal['shipped_at'] ?? null);

        if ($shippedAt === null) {
            return [];
        }

        $deliveredAt = $this->date($shipment->internal['delivered_at'] ?? null);
        $scenario = (string) ($shipment->internal['scenario'] ?? Shipment::SCENARIO_ON_TIME);
        $meta = (array) ($shipment->internal['meta'] ?? []);
        $return = $shipment->direction === 'return';
        $day = $shippedAt->copy()->startOfDay();

        $events = [
            $this->event($day->copy()->setTime(17, 40), 'picked_up', $return
                ? 'The return shipment has been handed in at a DHL retail outlet.'
                : 'The shipment has been handed over to DHL.', $return ? 'Retail outlet' : 'Start parcel center'),
            $this->event($day->copy()->addDay()->setTime(3, 15), 'in_transit', 'The shipment has been processed in the parcel center.', 'Parcel center'),
        ];

        if ($scenario === Shipment::SCENARIO_DELAYED) {
            $events[] = $this->event($day->copy()->addDays(2)->setTime(9, 5), 'delayed',
                'The shipment is delayed due to high volume in the parcel center. It will be delivered as soon as possible.', 'Parcel center');
        }

        if ($scenario === Shipment::SCENARIO_LOST) {
            $events[] = $this->event($day->copy()->addDays(2)->setTime(6, 30), 'arrived', 'The shipment has arrived at the destination parcel center.', 'Destination parcel center');

            if (isset($meta['investigation_opened_days_ago'])) {
                $events[] = $this->event(Carbon::now()->subDays((int) $meta['investigation_opened_days_ago'])->setTime(11, 0), 'investigation',
                    'A tracing request has been opened for this shipment. DHL is looking for it.');
            }
        }

        if ($scenario === Shipment::SCENARIO_ON_TIME && $deliveredAt === null) {
            $events[] = $this->event($day->copy()->addDay()->setTime(22, 10), 'arrived', 'The shipment has arrived at the destination parcel center.', 'Destination parcel center');
        }

        if ($deliveredAt !== null) {
            $deliveryDay = $deliveredAt->copy()->startOfDay();
            $events[] = $this->event($deliveryDay->copy()->setTime(8, 20), 'out_for_delivery', $return
                ? 'The return shipment is on its way to the sender.'
                : 'The shipment is out for delivery.');
            $events[] = $this->event($deliveryDay->copy()->setTime(12, 45), 'delivered', match (true) {
                $return => 'The return shipment has been delivered to the sender.',
                $scenario === Shipment::SCENARIO_NOT_RECEIVED => 'The shipment has been delivered to the drop-off location agreed with the recipient.',
                default => 'The shipment has been delivered.',
            });
        }

        $now = Carbon::now();

        return array_values(array_filter($events, fn (TrackingEvent $event) => Carbon::parse($event->at)->lessThanOrEqualTo($now)));
    }

    private function event(Carbon $at, string $code, string $description, ?string $location = null): TrackingEvent
    {
        return new TrackingEvent($at->toIso8601String(), $code, $description, $location);
    }

    private function date(mixed $iso): ?Carbon
    {
        return is_string($iso) && $iso !== '' ? Carbon::parse($iso) : null;
    }
}
