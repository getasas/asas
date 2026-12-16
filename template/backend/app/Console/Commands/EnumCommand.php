<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\text;

class EnumCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:enum';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new enum class';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        try {
            $name      = ucwords(text('What is the name of the enum?', required: true));
            $data_type = $this->choice(
                'What is the data type of the enum?',
                ['string', 'int'],
                0
            );
            $path = app_path("Enums/{$name}.php");

            if (file_exists($path)) {
                $this->error('Enum already exists!');

                return;
            }

            $states = [];

            do {
                $stateName  = strtoupper(text('Enter state name:', required: true));
                $stateValue = text("Enter value for $stateName:", required: true);

                if (($data_type === 'int') && ! preg_match('/^-?\d+$/', $stateValue)) {
                    $this->warn('Value must be an integer for int data type.');

                    continue;
                }

                if (empty($stateName) || empty($stateValue)) {
                    $this->warn('State name and value cannot be empty.');

                    continue;
                }

                if (! preg_match('/^[A-Z_]+$/', $stateName)) {
                    $this->warn('State name must contain only uppercase letters and underscores.');

                    continue;
                }

                $states[] = "case $stateName = '$stateValue';";
            } while (confirm('Do you want to add another state?', default: true));

            $stub = file_get_contents(base_path('stubs/enum.stub'));
            $stub = str_replace('{{name}}', $name, $stub);
            $stub = str_replace('{{type}}', $data_type, $stub);
            $stub = str_replace('{{states}}', implode("\n", $states), $stub);

            file_put_contents($path, $stub);

            $this->info("Enum {$name} created successfully!");
        } catch (\Throwable $e) {
            $this->error('An error occurred: '.$e->getMessage());
            log_activity('error', [
                'message' => 'Failed to create enum',
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
        }
    }
}
