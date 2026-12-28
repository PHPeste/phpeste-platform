<?php

declare(strict_types=1);

namespace PHPeste\Community\Tenancy;

use PHPeste\Community\Contracts\EditionDirectory;
use PHPeste\Community\Enums\EditionStatus;
use PHPeste\Community\Enums\SiteMode;
use PHPeste\Community\Models\Edition;

class EloquentEditionDirectory implements EditionDirectory
{
    public function isPublished(string $editionId): bool
    {
        return Edition::query()
            ->whereKey($editionId)
            ->where('status', '!=', EditionStatus::Draft)
            ->exists();
    }

    public function summary(string $editionId): ?array
    {
        $edition = Edition::query()->find($editionId);

        if (!$edition instanceof Edition) {
            return null;
        }

        return [
            'id' => $edition->id,
            'name' => $edition->name,
            'starts_on' => $edition->starts_on?->toDateString(),
            'ends_on' => $edition->ends_on?->toDateString(),
            'city' => $edition->city,
            'state' => $edition->state?->value,
            'timezone' => $edition->timezone,
            'status' => $edition->status->value,
        ];
    }

    public function communityId(string $editionId): ?string
    {
        $community = Edition::query()->whereKey($editionId)->value('community_id');

        return is_string($community) ? $community : null;
    }

    public function names(array $editionIds): array
    {
        $names = [];

        foreach (Edition::query()->whereKey($editionIds)->oldest('starts_on')->get(['id', 'name', 'starts_on']) as $edition) {
            $names[$edition->id] = ['id' => $edition->id, 'name' => $edition->name, 'starts_on' => $edition->starts_on?->toDateString()];
        }

        return $names;
    }

    public function previousEditions(string $editionId): array
    {
        $edition = Edition::query()->find($editionId);

        if (!$edition instanceof Edition || $edition->starts_on === null) {
            return [];
        }

        $previous = [];

        foreach (Edition::query()
            ->where('community_id', $edition->community_id)
            ->whereKeyNot($edition->id)
            ->where('status', '!=', EditionStatus::Draft)
            ->whereNotNull('starts_on')
            ->where('starts_on', '<', $edition->starts_on)
            ->oldest('starts_on')
            ->get(['id', 'name', 'starts_on']) as $earlier) {
            $previous[] = ['id' => $earlier->id, 'name' => $earlier->name, 'year' => (int) $earlier->starts_on?->format('Y')];
        }

        return $previous;
    }

    public function laterEditions(string $editionId): array
    {
        $edition = Edition::query()->find($editionId);

        if (!$edition instanceof Edition || $edition->starts_on === null) {
            return [];
        }

        $later = [];

        foreach (Edition::query()
            ->where('community_id', $edition->community_id)
            ->whereKeyNot($edition->id)
            ->where('starts_on', '>', $edition->starts_on)
            ->get(['id']) as $next) {
            $later[] = $next->id;
        }

        return $later;
    }

    public function site(string $editionId): array
    {
        $edition = Edition::query()->find($editionId);

        return [
            'mode' => $edition?->site_mode->value ?? SiteMode::Platform->value,
            'external_url' => $edition?->site_mode === SiteMode::External ? $edition->external_site_url : null,
        ];
    }
}
