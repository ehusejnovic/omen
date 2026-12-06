<?php

namespace App\Http\Controllers;

use App\Http\Requests\GridTradeImportRequest;
use App\Services\Grid\BotOrderHistoryImporter;
use App\Services\Grid\BotOrderHistoryParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use UnexpectedValueException;

class GridTradeImportController extends Controller
{
    /**
     * Journal the bots in an uploaded Binance bot order history export.
     */
    public function __invoke(GridTradeImportRequest $request, BotOrderHistoryImporter $importer): RedirectResponse
    {
        $file = $request->file('file');

        try {
            $summary = $importer->import(
                $request->user(),
                $file->getRealPath(),
                BotOrderHistoryParser::utcOffsetFromFilename($file->getClientOriginalName()),
                $request->integer('leverage'),
            );
        } catch (UnexpectedValueException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(
            'Import finished: :created new, :updated updated, :unchanged already up to date, :skipped skipped (never filled).',
            $summary,
        )]);

        return to_route('grid-trades.index');
    }
}
