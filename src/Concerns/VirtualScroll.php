<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use LogicException;
use PowerComponents\Turbine\Components\SetUp\Footer;

/**
 * PowerGrid::virtualScroll(): the rendered rows are an ordinary page. The browser (pgVirtualScroll) picks its
 * number and size from the scroll position, so every datasource, filter and sort works unchanged.
 */
trait VirtualScroll
{
    /** Rows of the first render. Even, like the sizes the browser picks: zebra rows keep their colour. */
    private const int FIRST_VIRTUAL_ROWS = 60;

    /**
     * Called by the browser when the visible rows get close to the edge of the rendered ones.
     * shortcut: each call counts the records again, reuse the total when Turbine's pagination accepts one.
     */
    public function showRows(int $page, int $perPage): void
    {
        if (! isset($this->setUp['virtualScroll'])) {
            return;
        }

        $footer = (array) data_get($this->setUp, 'footer', []);
        $footer['perPage'] = max(1, $perPage);
        $this->setUp['footer'] = $footer;

        $this->setPage($page, $this->virtualPageName($footer));
    }

    /**
     * Where the rendered rows are among all records; null without virtualScroll().
     *
     * @return array{offset: int, total: int, query: string, max: int}|null
     */
    public function virtualWindow(): ?array
    {
        $records = isset($this->setUp['virtualScroll']) ? $this->records : null;

        if (! $records instanceof LengthAwarePaginator) {
            return null;
        }

        return [
            'offset' => ($records->currentPage() - 1) * $records->perPage(),
            'total' => $records->total(),
            'query' => $this->selectionFingerprint(),
            'max' => $this->maxPerPage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $setUp
     * @return array<string, mixed>
     *
     * @throws LogicException
     */
    private function withVirtualScroll(array $setUp): array
    {
        if (! isset($setUp['virtualScroll'])) {
            return $setUp;
        }

        $footer = $setUp['footer'] ?? null;
        $footer = $footer instanceof Footer ? $footer : new Footer();

        $conflict = match (true) {
            isset($setUp['detail']) => 'detail()',
            isset($setUp['responsive']) => 'responsive()',
            $footer->cursorPagination => 'cursorPagination()',
            $this->groupBy !== '' => 'groupBy',
            default => null,
        };

        if ($conflict !== null) {
            throw new LogicException("PowerGrid::virtualScroll() needs rows of the same height and a known total: it cannot be combined with {$conflict}.");
        }

        $footer->perPage = self::FIRST_VIRTUAL_ROWS;
        $footer->perPageValues = [];
        $footer->pagination = theme_view('table.virtual-count');
        // 'min' paginates without counting, and the scroll height needs the total.
        $footer->recordCount = $footer->recordCount === 'min' ? 'short' : $footer->recordCount;

        // Livewire puts a page it initializes itself in the URL: every few rows would add a browser history entry.
        $this->paginators[$this->virtualPageName($footer)] ??= 1;

        return [...$setUp, 'footer' => $footer];
    }

    private function virtualPageName(mixed $footer): string
    {
        $pageName = data_get($footer, 'pageName');

        return is_string($pageName) && $pageName !== '' ? $pageName : 'page';
    }
}
