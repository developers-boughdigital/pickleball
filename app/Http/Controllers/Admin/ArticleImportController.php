<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\Articles\CalendarImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Imports from the editorial calendar workbook: the Categories sheet and the Calendar sheet. */
class ArticleImportController extends Controller
{
    /** type => [label, permission, page to go back to]. */
    public const TYPES = [
        'categories' => ['Categories', 'articles.update', 'admin.articles.categories'],
        'calendar' => ['Calendar articles', 'articles.create', 'admin.articles.calendar'],
    ];

    public function store(Request $request, string $type, CalendarImport $import): RedirectResponse
    {
        [$label, $permission, $page] = self::TYPES[$type];
        abort_unless($request->user()->can($permission), 403);

        $request->validateWithBag('import', [
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,csv'],
        ], ['file.extensions' => 'Upload an .xlsx or .csv file.', 'file.required' => 'Choose a file to import.']);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        try {
            $result = $type === 'categories'
                ? $import->categories($file->getRealPath(), $extension)
                : $import->articles($file->getRealPath(), $extension, $request->user());
        } catch (RuntimeException $error) {
            return redirect()->route($page)->withErrors(['file' => $error->getMessage()], 'import');
        }

        $summary = $this->summary($type, $result);
        ActivityLog::record("article_{$type}.imported", "Imported {$label} from {$file->getClientOriginalName()}: {$summary}", succeeded: ! $result['errors']);

        // The lists ride in the session, so a re-import of the whole workbook shows the first 200.
        $cap = fn (array $lines) => count($lines) > 200 ? [...array_slice($lines, 0, 200), 'And '.(count($lines) - 200).' more.'] : $lines;

        return redirect()->route($page)->with([
            'status' => "{$label} imported: {$summary}.",
            'import' => [...$result, 'duplicates' => $cap($result['duplicates']), 'errors' => $cap($result['errors']), 'duplicate_count' => count($result['duplicates']), 'error_count' => count($result['errors']), 'type' => $type, 'file' => $file->getClientOriginalName()],
        ]);
    }

    /** A blank sheet with the workbook's headers. */
    public function template(Request $request, string $type): StreamedResponse
    {
        abort_unless($request->user()->can(self::TYPES[$type][1]), 403);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        return response()->streamDownload(
            fn () => CalendarImport::template($type, $format),
            "{$type}-template.{$format}",
            ImportController::contentType($format),
        );
    }

    private function summary(string $type, array $result): string
    {
        $parts = [$type === 'categories'
            ? "{$result['created']} ".str('category')->plural($result['created']).' added'
            : "{$result['created']} draft ".str('article')->plural($result['created'])." added, {$result['planned']} put on the calendar"];
        $result['duplicates'] && $parts[] = count($result['duplicates']).' duplicates skipped';
        $result['errors'] && $parts[] = count($result['errors']).' with problems';

        return implode(', ', $parts);
    }
}
