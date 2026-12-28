<?php

declare(strict_types=1);

namespace PHPeste\Program\Overview;

use PHPeste\Community\Contracts\EditionOverviewContributor;
use PHPeste\Community\Data\OverviewContribution;
use PHPeste\Community\Enums\EditionPermission;
use PHPeste\Program\Models\ProgramSettings;
use PHPeste\Program\Models\Session;

class ProgramOverviewContributor implements EditionOverviewContributor
{
    public function contribute(string $editionId): OverviewContribution
    {
        $pending = [];
        $unscheduled = Session::query()->forEdition($editionId)->whereNull('starts_at')->count();

        if ($unscheduled > 0) {
            $pending[] = $this->item('program_unscheduled', sprintf('%d %s sem horário na grade', $unscheduled, $unscheduled === 1 ? 'sessão' : 'sessões'), 'Abrir grade');
        }

        $settings = ProgramSettings::query()->find($editionId);

        if ($settings instanceof ProgramSettings && $settings->published_version > 0 && $settings->hasUnpublishedChanges()) {
            $pending[] = $this->item('program_unpublished', 'A grade tem mudanças que o público ainda não vê', 'Revisar e publicar');
        }

        return new OverviewContribution(pending: $pending);
    }

    /**
     * @return array{key: string, title: string, tone: string, tag: string, action_label: string, action_path: string, priority: int, permission: EditionPermission}
     */
    private function item(string $key, string $title, string $action): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'tone' => 'info',
            'tag' => 'Programação',
            'action_label' => $action,
            'action_path' => '/programacao',
            'priority' => 3,
            'permission' => EditionPermission::ManageProgram,
        ];
    }
}
