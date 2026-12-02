<?php

use Illuminate\Support\Facades\File;

it('scaffolds a version change and explains how to release it', function () {
    $path = app_path('Api/Changes/RenameSectionLayouts.php');

    try {
        $this->artisan('make:api-version-change', ['name' => 'RenameSectionLayouts', '--api-version' => '2027-03-01'])
            ->expectsOutputToContain("'2027-03-01' => [\\App\\Api\\Changes\\RenameSectionLayouts::class],")
            ->assertSuccessful();

        expect(File::get($path))
            ->toContain('namespace App\Api\Changes;')
            ->toContain('class RenameSectionLayouts extends VersionChange')
            ->toContain('public function routes(): array');
    } finally {
        File::delete($path);
    }
});
