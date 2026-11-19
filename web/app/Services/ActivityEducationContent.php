<?php

namespace App\Services;

class ActivityEducationContent
{
    public const VERSION = 'activity-context-v1';

    private const CONTENT = [
        'walking' => 'Walking is a land-based form of movement; routes can differ in surface, incline, surroundings and access.',
        'cycling' => 'Cycling uses a wheeled cycle; stationary, road and trail settings can differ in equipment and surroundings.',
        'swimming' => 'Swimming takes place in water; pool and open-water environments differ in conditions, access and surroundings.',
        'dancing' => 'Dance styles vary in rhythm, steps, coordination and whether movement is solo or shared.',
        'gardening' => 'Gardening is task-based: planting, watering and tending involve different movements and settings.',
    ];

    /**
     * @param  array<string, string>  $content
     */
    public function __construct(
        private readonly array $content = self::CONTENT,
        private readonly string $version = self::VERSION,
    ) {}

    public function forPreference(?string $movementInterest): ?string
    {
        return $movementInterest !== null
            ? ($this->content[$movementInterest] ?? null)
            : null;
    }

    public function fingerprintFor(string $movementInterest, string $content, string $explanation): string
    {
        return hash('sha256', json_encode([
            'version' => $this->version,
            'movement_interest' => $movementInterest,
            'content' => $content,
            'explanation' => $explanation,
        ], JSON_THROW_ON_ERROR));
    }
}
