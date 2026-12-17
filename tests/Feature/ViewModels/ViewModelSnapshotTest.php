<?php

namespace PowerComponents\LivewirePowerGrid\Tests\Feature\ViewModels;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid};
use PowerComponents\LivewirePowerGrid\Themes\{DaisyUI, Flux, Tailwind};

function normalizeViewModelSnapshotHtml(string $html): string
{
    $html = preg_replace('/wire:id="[^"]+"/', 'wire:id="LIVEWIRE_ID"', $html) ?? $html;
    $html = preg_replace('/\s+/', ' ', $html) ?? $html;

    return trim(str_replace('> <', ">\n<", $html));
}

function extractViewModelNodeHtml(string $fullHtml, string $xpathQuery): string
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$fullHtml);
    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query($xpathQuery);

    if ($nodes === false || $nodes->length === 0) {
        return '';
    }

    return normalizeViewModelSnapshotHtml((string) $dom->saveHTML($nodes->item(0)));
}

/**
 * @return array{select: string, input_text: string, cols: string, summarize_header: string, summarize_footer: string}
 */
function renderViewModelSnapshots(string $themeClass): array
{
    $originalTheme = config('livewire-powergrid.theme');

    try {
        config()->set('livewire-powergrid.theme', $themeClass);

        $selectGrid = new class() extends PowerGridComponent
        {
            public string $tableName = 'vm-select-grid';

            public function setUp(): array
            {
                return [
                    PowerGrid::header()->showSearchInput(),
                    PowerGrid::footer(),
                ];
            }

            public function datasource(): Collection
            {
                return collect([
                    ['id' => 1, 'name' => 'Alpha', 'category_id' => 1],
                    ['id' => 2, 'name' => 'Beta', 'category_id' => 2],
                ]);
            }

            public function fields(): PowerGridFields
            {
                return PowerGrid::fields()
                    ->add('id')
                    ->add('name')
                    ->add('category_id');
            }

            public function columns(): array
            {
                return [
                    Column::make('ID', 'id'),
                    Column::make('Name', 'name'),
                    Column::make('Category', 'category_id'),
                ];
            }

            public function filters(): array
            {
                return [
                    Filter::inputText('name', 'name'),
                    Filter::multiSelect('category_id', 'category_id')
                        ->dataSource([
                            ['id' => 1, 'name' => 'Starters'],
                            ['id' => 2, 'name' => 'Mains'],
                        ])
                        ->optionValue('id')
                        ->optionLabel('name'),
                ];
            }
        };

        $selectHtml = Livewire::test($selectGrid::class)->html();

        $summaryGrid = new class() extends PowerGridComponent
        {
            public string $tableName = 'vm-summary-grid';

            public function setUp(): array
            {
                return [
                    PowerGrid::header(),
                    PowerGrid::footer(),
                ];
            }

            public function datasource(): Collection
            {
                return collect([
                    ['id' => 1, 'name' => 'Alpha', 'price' => 10.5],
                    ['id' => 2, 'name' => 'Beta', 'price' => 20.5],
                ]);
            }

            public function fields(): PowerGridFields
            {
                return PowerGrid::fields()
                    ->add('id')
                    ->add('name')
                    ->add('price');
            }

            public function columns(): array
            {
                return [
                    Column::make('ID', 'id'),
                    Column::make('Name', 'name'),
                    Column::make('Price', 'price')
                        ->summarize('sum', 'Sum', header: true, footer: true)
                        ->summarize('count', 'Count', header: true, footer: true)
                        ->summarize('min', 'Min', header: true, footer: true)
                        ->summarize('max', 'Max', header: true, footer: true)
                        ->summarize('avg', 'Avg', header: true, footer: true)
                        ->withSummary('double', 'Double', fn ($rows) => $rows->sum('price') * 2, header: true, footer: true),
                ];
            }
        };

        $summaryHtml = Livewire::test($summaryGrid::class)->html();

        return [
            'select' => extractViewModelNodeHtml($selectHtml, '//*[@x-data="pgSlimSelect"]'),
            'input_text' => extractViewModelNodeHtml($selectHtml, '//*[@data-cy="input_text_vm-select-grid_name"]/ancestor::div[3]'),
            'cols' => extractViewModelNodeHtml($selectHtml, '//th[@data-column="name"]'),
            'summarize_header' => extractViewModelNodeHtml($summaryHtml, '//tr[contains(@*, "summarize-header-vm-summary-grid")]'),
            'summarize_footer' => extractViewModelNodeHtml($summaryHtml, '//tr[contains(@*, "summarize-footer-vm-summary-grid")]'),
        ];
    } finally {
        config()->set('livewire-powergrid.theme', $originalTheme);
    }
}

it('matches select and summarize HTML snapshots across Tailwind, Flux, and DaisyUI', function (string $themeName, string $themeClass) {
    $actual = renderViewModelSnapshots($themeClass);

    foreach ($actual as $part => $html) {
        expect($html)->not->toBeEmpty("Failed extracting {$part} for {$themeName}");

        $snapshotPath = dirname(__DIR__, 2)."/Fixtures/snapshots/view-models/{$themeName}-{$part}.html";

        if (! file_exists($snapshotPath)) {
            if (! is_dir(dirname($snapshotPath))) {
                mkdir(dirname($snapshotPath), 0777, true);
            }

            file_put_contents($snapshotPath, $html."\n");
        }

        expect($html)->toBe(trim((string) file_get_contents($snapshotPath)));
    }
})->with([
    'tailwind' => ['tailwind', Tailwind::class],
    'flux' => ['flux', Flux::class],
    'daisyui' => ['daisyui', DaisyUI::class],
]);
