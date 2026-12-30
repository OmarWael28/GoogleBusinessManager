<?php
namespace App\Contracts;

use App\Models\GoogleConnection;

interface AnalyticsProvider
{
    public function accountSummaries(GoogleConnection $c): array;
    public function batchReport(GoogleConnection $c, string $property, array $requests): array;
    public function realtime(GoogleConnection $c, string $property): array;
}
