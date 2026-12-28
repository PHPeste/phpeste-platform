<?php

declare(strict_types=1);

namespace PHPeste\Program\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use PHPeste\Community\Contracts\EditionCloner;
use PHPeste\Community\Contracts\EditionOverviewContributor;
use PHPeste\Program\Cloning\ProgramCloner;
use PHPeste\Program\Contracts\PublishedProgram;
use PHPeste\Program\Events\ProgramPublished;
use PHPeste\Program\Listeners\RefreshPublicProgramCache;
use PHPeste\Program\Overview\ProgramOverviewContributor;
use PHPeste\Program\Publication\DatabasePublishedProgram;

class ProgramServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PublishedProgram::class, DatabasePublishedProgram::class);
        $this->app->tag([ProgramCloner::class], EditionCloner::TAG);
        $this->app->tag([ProgramOverviewContributor::class], EditionOverviewContributor::TAG);
    }

    public function boot(): void
    {
        Event::listen(ProgramPublished::class, RefreshPublicProgramCache::class);
    }
}
