<?php

namespace Krivbass3d\SupportCopilot\Orders;

final class NullTrackingProvider implements TrackingProvider
{
    public function events(ShipmentSummary $shipment): array
    {
        return [];
    }
}
