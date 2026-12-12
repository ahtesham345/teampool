<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\FanContribution;
use App\Services\Payments\ContributionService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every query is scoped to the logged-in fan inside ContributionService. */
final class MyContributionController extends Controller
{
    public function __construct(private readonly ContributionService $contributions) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Contributions/Index', [
            'contributions' => array_map(
                static fn (FanContribution $c): array => $c->toArray(),
                $this->contributions->forFan((int) $request->user()->id),
            ),
        ]);
    }

    public function show(Request $request, string $reference): Response
    {
        $contribution = $this->contributions->findForFan((int) $request->user()->id, $reference);

        abort_if($contribution === null, 404);

        return Inertia::render('Contributions/Show', ['contribution' => $contribution->toArray()]);
    }
}
