<?php

namespace App\Http\Controllers;

use App\Models\PageLayout;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pages made from scratch in the page builder, at /{path}. It's the fallback route, last in web.php. */
class BuiltPageController extends Controller
{
    public function __invoke(Request $request): View
    {
        $page = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $request->path()) ? PageLayout::where('path', $request->path())->first() : null;

        // Before it's published, only people who can open the builder see it (as a draft preview).
        $editorPreview = $request->query('layout') === 'draft' || $request->query('builder') === 'blocks';
        abort_unless($page && ($page->published_at || ($editorPreview && $request->user()?->can('pages.view'))), 404);

        return view('built-page', ['page' => $page]);
    }
}
