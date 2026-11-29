<?php

use Spatie\TypeScriptTransformer\TypeScriptTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfig;

it('keeps generated TypeScript contracts in sync with their PHP sources', function (): void {
    $output = tempnam(sys_get_temp_dir(), 'moers-types-');

    try {
        $config = app(TypeScriptTransformerConfig::class)->outputFile($output);
        app(TypeScriptTransformer::class, ['config' => $config])->transform();

        expect(file_get_contents($output))
            ->toContain('declare namespace Modules.Events.Data')
            ->toContain('declare namespace App.Data')
            ->toBe(file_get_contents(resource_path('js/types/generated.d.ts')));
    } finally {
        unlink($output);
    }
});
