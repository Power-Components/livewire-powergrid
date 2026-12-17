<?php

namespace PowerComponents\LivewirePowerGrid\Tests\Feature\Themes;

use DOMDocument;
use DOMXPath;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid};
use PowerComponents\LivewirePowerGrid\Support\ThemeManager;
use PowerComponents\LivewirePowerGrid\Themes\{DaisyUI, Flux, Tailwind, Theme};

/**
 * Normalize dynamic Livewire attributes and whitespace so HTML snapshots stay deterministic.
 */
function normalizeThemeSnapshotHtml(string $html): string
{
    $html = preg_replace('/x-multisort-shift-click="[^"]+"/', 'x-multisort-shift-click="LIVEWIRE_ID"', $html) ?? $html;
    $html = preg_replace('/\s+/', ' ', $html) ?? $html;

    return trim(str_replace('> <', ">\n<", $html));
}

function extractSnapshotNodeHtml(string $fullHtml, string $xpathQuery): string
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$fullHtml);
    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query($xpathQuery);

    if ($nodes === false || $nodes->length === 0) {
        return '';
    }

    return normalizeThemeSnapshotHtml((string) $dom->saveHTML($nodes->item(0)));
}

/**
 * @return array<string, string>
 */
function renderTableViewSnapshots(string $themeClass): array
{
    $originalTheme = config('livewire-powergrid.theme');

    try {
        config()->set('livewire-powergrid.theme', $themeClass);

        $headerGrid = new class() extends PowerGridComponent
        {
            public string $tableName = 'snapshot-header-grid';

            public function setUp(): array
            {
                $this->showCheckBox();

                return [
                    PowerGrid::header(),
                    PowerGrid::footer(),
                ];
            }

            public function datasource()
            {
                return collect([['id' => 1, 'name' => 'Pastel']]);
            }

            public function fields(): PowerGridFields
            {
                return PowerGrid::fields()->add('id')->add('name');
            }

            public function columns(): array
            {
                return [
                    Column::make('Name', 'name')->sortable(),
                    Column::action('Action'),
                ];
            }
        };

        $headerLivewire = Livewire::test($headerGrid::class);
        $headerHtml = extractSnapshotNodeHtml($headerLivewire->html(), '//thead');

        /** @var PowerGridComponent $componentInstance */
        $componentInstance = $headerLivewire->instance();

        $checkboxRowHtml = normalizeThemeSnapshotHtml(
            view(theme_view('table.checkbox-row'), [
                'row' => (object) ['id' => 1, '__turbine_rules' => []],
                'attribute' => 1,
                'tableName' => $componentInstance->tableName,
                '__partial' => $componentInstance,
            ])->render()
        );

        $radioGrid = new class() extends PowerGridComponent
        {
            public string $tableName = 'snapshot-radio-grid';

            public function setUp(): array
            {
                $this->showRadioButton('id');

                return [PowerGrid::footer()];
            }

            public function datasource()
            {
                return collect([['id' => 1, 'name' => 'Pastel']]);
            }

            public function fields(): PowerGridFields
            {
                return PowerGrid::fields()->add('id')->add('name');
            }

            public function columns(): array
            {
                return [Column::make('Name', 'name')];
            }
        };

        $radioRowHtml = extractSnapshotNodeHtml(
            Livewire::test($radioGrid::class)->html(),
            '//tbody//tr[@data-pg-row-id]//td[.//input[@type="radio"]]',
        );

        $inlineFilterGrid = new class() extends PowerGridComponent
        {
            public string $tableName = 'snapshot-inline-filters-grid';

            public function setUp(): array
            {
                $this->showCheckBox();

                return [PowerGrid::footer()];
            }

            public function datasource()
            {
                return collect([['id' => 1, 'name' => 'Pastel']]);
            }

            public function fields(): PowerGridFields
            {
                return PowerGrid::fields()->add('id')->add('name');
            }

            public function columns(): array
            {
                return [Column::make('Name', 'name')];
            }

            public function filters(): array
            {
                return [Filter::inputText('name')];
            }
        };

        $inlineFiltersHtml = extractSnapshotNodeHtml(
            Livewire::test($inlineFilterGrid::class)->html(),
            '//tbody//tr[@data-pg-inline-filters]',
        );

        $emptyGrid = new class() extends PowerGridComponent
        {
            public string $tableName = 'snapshot-empty-grid';

            public function datasource()
            {
                return collect([]);
            }

            public function fields(): PowerGridFields
            {
                return PowerGrid::fields()->add('id')->add('name');
            }

            public function columns(): array
            {
                return [Column::make('Name', 'name')];
            }
        };

        $thEmptyHtml = extractSnapshotNodeHtml(
            Livewire::test($emptyGrid::class)->html(),
            '//tbody//tr[1]',
        );

        return [
            'header' => $headerHtml,
            'checkbox-row' => $checkboxRowHtml,
            'radio-row' => $radioRowHtml,
            'inline-filters' => $inlineFiltersHtml,
            'th-empty' => $thEmptyHtml,
        ];
    } finally {
        config()->set('livewire-powergrid.theme', $originalTheme);
    }
}

it('matches baseline HTML snapshots for table views across themes', function (string $themeName, string $themeClass) {
    $actual = renderTableViewSnapshots($themeClass);

    foreach ($actual as $section => $html) {
        expect($html)->not->toBeEmpty("Rendered {$section} HTML should not be empty for {$themeName}");

        $path = __DIR__."/../../Fixtures/snapshots/table-views/{$themeName}-{$section}.html";

        expect(file_exists($path))->toBeTrue("Missing snapshot fixture: {$path}");

        $expected = trim((string) file_get_contents($path));

        expect($html)->toBe($expected);
    }
})->with([
    'tailwind' => ['tailwind', Tailwind::class],
    'flux' => ['flux', Flux::class],
    'daisyui' => ['daisyui', DaisyUI::class],
]);

it('resolves legacy checkbox and radio token aliases bidirectionally without overriding explicit empty tokens', function () {
    $legacyTheme = new class() extends Theme
    {
        protected ?string $parentTheme = null;

        public function struct(): array
        {
            return [
                'checkbox' => [
                    'th' => 'legacy-cb-th',
                    'base' => 'legacy-cb-base',
                    'label' => 'legacy-cb-label',
                    'input' => 'legacy-cb-input',
                ],
                'radio' => [
                    'th' => 'legacy-radio-th',
                    'base' => 'legacy-radio-base',
                    'label' => 'legacy-radio-label',
                    'input' => 'legacy-radio-input',
                ],
            ];
        }
    };

    ThemeManager::clearCache();
    app()->instance('powergrid.theme', $legacyTheme);

    expect($legacyTheme->get('table.checkbox.th'))->toBe('legacy-cb-th')
        ->and($legacyTheme->get('table.checkbox.base'))->toBe('legacy-cb-base')
        ->and($legacyTheme->get('table.checkbox.label'))->toBe('legacy-cb-label')
        ->and($legacyTheme->get('table.checkbox.input'))->toBe('legacy-cb-input')
        ->and($legacyTheme->get('table.radio.th'))->toBe('legacy-radio-th')
        ->and($legacyTheme->get('table.radio.base'))->toBe('legacy-radio-base')
        ->and($legacyTheme->get('table.radio.label'))->toBe('legacy-radio-label')
        ->and($legacyTheme->get('table.radio.input'))->toBe('legacy-radio-input')
        ->and(theme('table.checkbox.input'))->toBe('legacy-cb-input')
        ->and(theme('table.radio.input'))->toBe('legacy-radio-input');

    $daisyui = new DaisyUI();
    app()->instance('powergrid.theme', $daisyui);
    ThemeManager::clearCache();

    expect($daisyui->get('table.checkbox.th'))->toBe('')
        ->and(theme('table.checkbox.th'))->toBe('')
        ->and($daisyui->get('checkbox.input'))->toBe('checkbox')
        ->and($daisyui->get('radio.input'))->toBe('radio');
});
