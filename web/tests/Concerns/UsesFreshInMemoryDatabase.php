<?php

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\DatabaseMigrations;

trait UsesFreshInMemoryDatabase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        // The in-memory test database is discarded with the test application.
        $this->beforeRefreshingDatabase();
        $this->refreshTestDatabase();
        $this->afterRefreshingDatabase();
    }
}
