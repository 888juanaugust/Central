<?php

namespace Tests\Feature\Client;

use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Tests\TestCase;

/** A file the forms accept (20 MB at most) also passes PHP and Livewire: PHP alone stops at 2 MB, less than a phone's photo. */
class UploadLimitTest extends TestCase
{
    private const LARGEST = 20 * 1024 * 1024;

    public function test_php_takes_the_largest_file_the_forms_accept(): void
    {
        $settings = parse_ini_file(public_path('.user.ini'));

        $this->assertGreaterThanOrEqual(self::LARGEST, ini_parse_quantity($settings['upload_max_filesize']));
        $this->assertGreaterThan(ini_parse_quantity($settings['upload_max_filesize']), ini_parse_quantity($settings['post_max_size']), 'the request holds more than the file');
        $this->assertLessThanOrEqual(32 * 1024 * 1024, ini_parse_quantity($settings['post_max_size']), 'the web server takes 32 MB at most');
    }

    public function test_livewire_takes_it_too(): void
    {
        $this->assertContains('max:'.self::LARGEST / 1024, FileUploadConfiguration::rules());
    }
}
