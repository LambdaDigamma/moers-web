<?php

namespace App\Console\Commands;

use Illuminate\Console\GeneratorCommand;
use Symfony\Component\Console\Input\InputOption;

class MakeApiVersionChange extends GeneratorCommand
{
    /**
     * @var string
     */
    protected $name = 'make:api-version-change';

    /**
     * @var string
     */
    protected $description = 'Create a breaking change for a new dated API version';

    /**
     * @var string
     */
    protected $type = 'API version change';

    public function handle(): ?bool
    {
        if (parent::handle() === false) {
            return false;
        }

        $version = $this->option('api-version') ?: now()->toDateString();
        $class = $this->qualifyClass($this->getNameInput());

        $this->components->info('Next steps:');
        $this->components->bulletList([
            'Build the new response shape in the controller or resource.',
            "Fill in description(), routes() and downgrade() of {$class}.",
            "Register it in config/api.php: '{$version}' => [\\{$class}::class],",
            'Regenerate the spec with `composer api:spec`.',
        ]);

        return null;
    }

    protected function getStub(): string
    {
        return base_path('stubs/api-version-change.stub');
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Api\\Changes';
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['api-version', null, InputOption::VALUE_REQUIRED, 'The dated version that introduces the change (defaults to today)'],
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if it already exists'],
        ];
    }
}
