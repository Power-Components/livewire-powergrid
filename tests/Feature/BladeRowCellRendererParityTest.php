<?php

namespace PowerComponents\LivewirePowerGrid\Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\Themes\Tailwind;

enum ParityStatusEnum: string
{
    case Active = 'active';
}

class StructureRowOverrideTheme extends Tailwind
{
    public function views(): array
    {
        return array_merge(parent::views(), [
            'table.row' => 'livewire-powergrid::components.structure.table.row',
        ]);
    }
}

/**
 * Extract rendered inner HTML for each <td> keyed by its `data-column` attribute.
 *
 * @return array<string, string>
 */
function extractRowCellsByColumn(string $html): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);

    $cells = [];
    $nodes = $xpath->query('//tbody//tr[@data-pg-row-id]//td[@data-column]');

    if ($nodes === false) {
        return [];
    }

    foreach ($nodes as $td) {
        $column = $td->attributes?->getNamedItem('data-column')?->nodeValue;

        if (! is_string($column) || $column === '') {
            continue;
        }

        $inner = '';
        foreach ($td->childNodes as $child) {
            $inner .= $dom->saveHTML($child);
        }

        $inner = preg_replace('/<!--\[if (?:BLOCK|ENDBLOCK)\]><!\[endif\]-->/', '', $inner) ?? $inner;

        $cells[$column] = trim(preg_replace('/\s+/', ' ', $inner) ?? $inner);
    }

    return $cells;
}

it('renders identical cell HTML between the fast path and structure/table/row.blade.php', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-row-renderer-parity';

        public function datasource()
        {
            return collect([
                [
                    'id' => 1,
                    'plain' => 'Pastel de Nata',
                    'escaped' => '<script>alert(1)</script><b>Hi & "Yo"</b>',
                    'status' => ParityStatusEnum::Active,
                    'styled' => 'Styled text',
                    'badge_class' => 'bg-amber-100',
                    'notes' => 'A very long description that should definitely be truncated',
                    'html_badge' => new HtmlString('<em class="badge">VIP</em>'),
                ],
            ]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()
                ->add('id')
                ->add('plain')
                ->add('escaped')
                ->add('status')
                ->add('styled')
                ->add('badge_class')
                ->add('notes')
                ->add('html_badge');
        }

        public function columns(): array
        {
            return [
                Column::make('Plain', 'plain'),
                Column::make('Escaped', 'escaped'),
                Column::make('Status', 'status')->contentClasses([
                    'active' => 'text-green-600',
                ]),
                Column::make('Styled', 'styled')
                    ->contentClasses('font-bold')
                    ->contentClassField('badge_class'),
                Column::make('Notes', 'notes')->limit(12)->tooltip(),
                Column::make('Badge', 'html_badge'),
            ];
        }
    };

    try {
        config()->set('livewire-powergrid.theme', Tailwind::class);
        $fastPathHtml = Livewire::test($component::class)->html();

        config()->set('livewire-powergrid.theme', StructureRowOverrideTheme::class);
        $bladeHtml = Livewire::test($component::class)->html();
    } finally {
        config()->set('livewire-powergrid.theme', Tailwind::class);
    }

    $fastPathCells = extractRowCellsByColumn($fastPathHtml);
    $bladeCells = extractRowCellsByColumn($bladeHtml);

    expect($fastPathCells)->toHaveKeys(['plain', 'escaped', 'status', 'styled', 'notes', 'html_badge'])
        ->and($bladeCells)->toBe($fastPathCells);
});

it('renders identical rawHtml closure cell HTML between the fast path and structure/table/row.blade.php', function () {
    $originalEscape = config('livewire-powergrid.escape_closure_fields', true);

    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-row-renderer-parity-raw';

        public function datasource()
        {
            return collect([['id' => 1, 'label' => 'VIP']]);
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()
                ->add('id')
                ->add('raw_col', fn ($row) => '<strong class="raw">'.e($row->label).'</strong>');
        }

        public function columns(): array
        {
            return [
                Column::make('Raw', 'raw_col'),
            ];
        }
    };

    try {
        config()->set('livewire-powergrid.escape_closure_fields', false);

        config()->set('livewire-powergrid.theme', Tailwind::class);
        $fastPathHtml = Livewire::test($component::class)->html();

        config()->set('livewire-powergrid.theme', StructureRowOverrideTheme::class);
        $bladeHtml = Livewire::test($component::class)->html();
    } finally {
        config()->set('livewire-powergrid.escape_closure_fields', $originalEscape);
        config()->set('livewire-powergrid.theme', Tailwind::class);
    }

    $fastPathCells = extractRowCellsByColumn($fastPathHtml);
    $bladeCells = extractRowCellsByColumn($bladeHtml);

    expect($fastPathCells['raw_col'])->toContain('<strong class="raw">VIP</strong>')
        ->and($bladeCells)->toBe($fastPathCells);
});
