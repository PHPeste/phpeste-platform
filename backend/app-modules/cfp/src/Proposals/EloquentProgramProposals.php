<?php

declare(strict_types=1);

namespace PHPeste\Cfp\Proposals;

use Illuminate\Contracts\Database\Query\Builder;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Cfp\Enums\ConfirmationStatus;
use PHPeste\Cfp\Models\CfpTrack;
use PHPeste\Cfp\Models\Proposal;
use PHPeste\Cfp\Models\ProposalSpeaker;

class EloquentProgramProposals implements ProgramProposals
{
    public function tracks(string $editionId): array
    {
        $tracks = CfpTrack::query()->forEdition($editionId)->orderBy('position')->orderBy('name')->get();

        return array_values($tracks->map(fn (CfpTrack $track): array => ['id' => $track->id, 'name' => $track->name])->all());
    }

    public function confirmed(string $editionId): array
    {
        $proposals = Proposal::query()->forEdition($editionId)
            ->whereHas('confirmation', fn (Builder $query) => $query->where('status', ConfirmationStatus::Confirmed->value))
            ->with('speakers')
            ->orderBy('number')
            ->get();

        return array_values($proposals->map(fn (Proposal $proposal): array => [
            'id' => $proposal->id,
            'title' => $proposal->title,
            'summary' => $proposal->summary,
            'format' => $proposal->format?->value,
            'minutes' => $proposal->format?->minutes(),
            'track_id' => $proposal->track_id,
            'speaker_ids' => array_values($proposal->speakers->sortByDesc('is_owner')->map(fn (ProposalSpeaker $speaker): string => $speaker->user_id)->all()),
        ])->all());
    }

    public function confirmedSpeakerIds(string $editionId): array
    {
        $speakers = ProposalSpeaker::query()->forEdition($editionId)
            ->whereHas('proposal.confirmation', fn (Builder $query) => $query->where('status', ConfirmationStatus::Confirmed->value))
            ->get();

        return array_values(array_unique($speakers->map(fn (ProposalSpeaker $speaker): string => $speaker->user_id)->all()));
    }
}
