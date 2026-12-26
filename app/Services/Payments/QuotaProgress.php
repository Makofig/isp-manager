<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;

class QuotaProgress
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    private const TTL_MINUTES = 30;

    public static function key(int $quotaId): string
    {
        return "quota_progress_{$quotaId}";
    }

    public static function queued(int $quotaId, int $total): void
    {
        self::store($quotaId, self::payload(self::STATUS_QUEUED, $total, 0, null));
    }

    public static function processing(int $quotaId, int $total): void
    {
        self::store($quotaId, self::payload(self::STATUS_PROCESSING, $total, 0, null));
    }

    public static function advance(int $quotaId, int $processed, int $total, ?string $client = null): void
    {
        self::store($quotaId, self::payload(self::STATUS_PROCESSING, $total, $processed, $client));
    }

    public static function complete(int $quotaId, int $total, int $processed): void
    {
        self::store($quotaId, self::payload(self::STATUS_SUCCESS, $total, $processed, null));
    }

    public static function fail(int $quotaId, string $message): void
    {
        $current = self::get($quotaId);

        if ($current['status'] === self::STATUS_SUCCESS) {
            return;
        }

        $payload = self::payload(
            self::STATUS_FAILED,
            $current['total'],
            $current['processed'],
            null
        );
        $payload['message'] = $message;

        self::store($quotaId, $payload);
    }

    /**
     * @return array{status: string, total: int, processed: int, client: string|null, percentage: int, message: string|null, updated_at: string}
     */
    public static function get(int $quotaId): array
    {
        $value = Cache::get(self::key($quotaId));

        if (! is_array($value)) {
            return self::payload(self::STATUS_QUEUED, 0, 0, null);
        }

        return array_merge(self::payload(self::STATUS_QUEUED, 0, 0, null), $value);
    }

    /**
     * @return array{status: string, total: int, processed: int, client: string|null, percentage: int, message: string|null, updated_at: string}
     */
    private static function payload(string $status, int $total, int $processed, ?string $client): array
    {
        $total = max(0, $total);
        $processed = max(0, min($processed, $total > 0 ? $total : $processed));
        $percentage = $total > 0
            ? (int) floor(min(100, ($processed / $total) * 100))
            : ($status === self::STATUS_SUCCESS ? 100 : 0);

        return [
            'status' => $status,
            'total' => $total,
            'processed' => $processed,
            'client' => $client,
            'percentage' => $percentage,
            'message' => null,
            'updated_at' => now()->toIso8601String(),
        ];
    }

    private static function store(int $quotaId, array $payload): void
    {
        Cache::put(self::key($quotaId), $payload, now()->addMinutes(self::TTL_MINUTES));
    }
}
