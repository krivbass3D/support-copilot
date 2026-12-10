<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Krivbass3d\SupportCopilot\Tests\TestCase;

/*
| Feature tests boot the package on Orchestra Testbench with a fresh
| PostgreSQL database; unit tests stay plain PHP.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
