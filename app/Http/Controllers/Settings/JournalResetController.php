<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\JournalResetRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class JournalResetController extends Controller
{
    /**
     * Delete every journaled trade of the user, which also resets their PnL and analytics.
     */
    public function __invoke(JournalResetRequest $request): RedirectResponse
    {
        $deleted = $request->user()->gridTrades()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Journal reset: :count trades deleted.', ['count' => $deleted])]);

        return to_route('grid-settings.edit');
    }
}
