<?php
namespace App\Contracts;

use App\Models\GoogleConnection;
use App\Models\Location;
use Carbon\CarbonInterface;

interface BusinessProvider
{
    public function ready(GoogleConnection $c): void;
    public function accounts(GoogleConnection $c): array;
    public function locations(GoogleConnection $c, string $account): array;
    public function reviews(GoogleConnection $c, string $location, ?string $page): array;
    public function summary(GoogleConnection $c, string $location): array;
    public function reply(GoogleConnection $c, string $location, string $review, ?string $comment): void;
    public function review(GoogleConnection $c, string $location, string $id): array;
    public function dailyMetrics(GoogleConnection $c, string $location, array $metrics, CarbonInterface $start, CarbonInterface $end): array;
    public function searchKeywords(GoogleConnection $c, string $location, CarbonInterface $startMonth, CarbonInterface $endMonth, ?string $page = null, int $pageSize = 100): array;
    public function post(GoogleConnection $c, Location $l, string $id): array;
    public function list(GoogleConnection $c, Location $l, ?string $page = null): array;
    public function create(GoogleConnection $c, Location $l, array $payload): array;
    public function update(GoogleConnection $c, Location $l, string $id, string $summary): void;
    public function delete(GoogleConnection $c, Location $l, string $id): void;
}
