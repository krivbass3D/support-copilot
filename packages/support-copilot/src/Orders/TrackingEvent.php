<?php

namespace Krivbass3d\SupportCopilot\Orders;

final readonly class TrackingEvent
{
    /**
     * @param  string  $at  ISO 8601 date and time
     * @param  string  $code  carrier-neutral code, e.g. picked_up, in_transit, delayed, delivered
     */
    public function __construct(
        public string $at,
        public string $code,
        public string $description,
        public ?string $location = null,
    ) {}

    /**
     * @return array{at: string, code: string, description: string, location: string|null}
     */
    public function toArray(): array
    {
        return [
            'at' => $this->at,
            'code' => $this->code,
            'description' => $this->description,
            'location' => $this->location,
        ];
    }
}
