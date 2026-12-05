<?php

namespace Krivbass3d\SupportCopilot\Orders;

/**
 * Carrier tracking (DHL API, or a mock in the demo). Called only for parcels
 * of an order the customer context was allowed to see.
 */
interface TrackingProvider
{
    /**
     * @return list<TrackingEvent> oldest first
     */
    public function events(ShipmentSummary $shipment): array;
}
