<?php

namespace Tests\Feature\System;

use App\Support\Database\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** MySQL/MariaDB reject identifiers over 64 characters; SQLite (the test database) does not. */
class DatabaseIdentifierTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_no_index_name_exceeds_the_mysql_limit(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('MySQL/MariaDB enforce the limit themselves (migrations would already have failed).');
        }
        $long = collect(DB::select("select name from sqlite_master where type = 'index' and name not like 'sqlite_%'"))
            ->pluck('name')
            ->filter(fn (string $name) => strlen($name) > Blueprint::MAX_IDENTIFIER)
            ->values()
            ->all();

        $this->assertSame([], $long, 'Index names longer than 64 characters fail on MySQL/MariaDB.');
    }

    public function test_long_automatic_names_are_shortened_deterministically(): void
    {
        $name = 'review_feedback_performance_review_id_reviewer_employee_id_unique';

        $this->assertSame(64, strlen(Blueprint::shorten($name)));
        $this->assertSame(Blueprint::shorten($name), Blueprint::shorten($name));
        $this->assertNotSame(Blueprint::shorten($name), Blueprint::shorten($name.'x'));
        $this->assertSame('users_email_unique', Blueprint::shorten('users_email_unique'));
    }
}
