<?php
namespace App\Services;

use App\Models\GoogleConnection;
use App\Models\Location;

class GooglePosts extends GoogleBusiness implements \App\Contracts\BusinessProvider
{
    private function url(Location $l, string $id = ''): string
    {
        return "https://mybusiness.googleapis.com/v4/{$l->account_name}/{$l->name}/localPosts".($id ? "/$id" : '');
    }

    /** Refreshes the token if needed, before anything is sent. */
    public function ready(GoogleConnection $c): void
    {
        $this->client($c);
    }

    public function review(GoogleConnection $c, string $location, string $id): array
    {
        return $this->client($c)->get("https://businessprofilereviews.googleapis.com/v1alpha/$location/reviews/$id")->throw()->json() ?? [];
    }

    public function post(GoogleConnection $c, Location $l, string $id): array
    {
        return $this->client($c)->get($this->url($l, $id))->throw()->json() ?? [];
    }

    public function list(GoogleConnection $c, Location $l, ?string $page = null): array
    {
        return $this->client($c)->get($this->url($l), array_filter(['pageToken' => $page]))->throw()->json() ?? [];
    }

    public function create(GoogleConnection $c, Location $l, array $payload): array
    {
        return $this->client($c)->post($this->url($l), $payload)->throw()->json() ?? [];
    }

    public function update(GoogleConnection $c, Location $l, string $id, string $summary): void
    {
        $this->client($c)->patch($this->url($l, $id).'?updateMask=summary', ['summary' => $summary])->throw();
    }

    public function delete(GoogleConnection $c, Location $l, string $id): void
    {
        $this->client($c)->delete($this->url($l, $id))->throw();
    }
}
