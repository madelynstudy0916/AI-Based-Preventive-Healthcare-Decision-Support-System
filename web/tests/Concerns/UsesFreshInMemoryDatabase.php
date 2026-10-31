<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Support\TestEnvironmentSafety;

trait UsesFreshInMemoryDatabase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        TestEnvironmentSafety::assertSafeDatabase($this->app);

        // The in-memory test database is discarded with the test application.
        $this->beforeRefreshingDatabase();
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();
    }
}
