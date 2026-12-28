<?php

namespace Tests;

use App\ProfilePicture;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ProfilePicture::DISK); //the demo data has pictures, they must not replace real ones
    }
}
