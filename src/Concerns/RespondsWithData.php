<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Illuminate\Http\{JsonResponse, Request};
use PowerComponents\LivewirePowerGrid\Support\Actions\ActionsResolver;
use PowerComponents\Turbine\Response\GridResponse;
use PowerComponents\Turbine\{Response, Turbine};

trait RespondsWithData
{
    public function toDataArray(?Request $request = null): GridResponse
    {
        $this->prepareForData($request ?? request());

        return Response::make($this)->envelope(
            actionsResolver: new ActionsResolver($this),
        );
    }

    public function toDataResponse(?Request $request = null): JsonResponse
    {
        return new JsonResponse($this->toDataArray($request));
    }

    protected function prepareForData(Request $request): void
    {
        // Only a component that was never mounted: a mounted one holds the order of its user.
        if ($this->columns === []) {
            $this->applyDefinitionSort();
        }

        $this->rebindServerOwnedState();
        $this->scrubClientFilters();

        $this->applyDefaultFilters();

        /** @var array<string, mixed> $payload */
        $payload = (array) ($request->input('powergrid') ?? $request->input('turbine', []));

        $search = $payload['search'] ?? null;

        if (is_scalar($search)) {
            $this->search = (string) $search;
        }

        $sortField = $payload['sortField'] ?? null;

        if (is_scalar($sortField)) {
            $this->sortField = (string) $sortField;
        }

        $sortDirection = $payload['sortDirection'] ?? null;

        if (is_scalar($sortDirection)) {
            $this->sortDirection = Turbine::sanitizeSortDirection((string) $sortDirection);
        }

        $rawFilters = $payload['filters'] ?? null;

        if (is_array($rawFilters)) {
            /** @var array<string, mixed> $rawFilters */
            $this->filters = $rawFilters;
            $this->canonicalizeFilters(prune: false);
        }

        $this->readyToLoad = true;
    }
}
