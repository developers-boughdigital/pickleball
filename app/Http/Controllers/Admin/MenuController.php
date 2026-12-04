<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(Request $request): View
    {
        $menu = array_key_exists((string) $request->query('menu'), MenuItem::MENUS) ? $request->query('menu') : 'main';

        return view('admin.menus.index', [
            'menu' => $menu,
            'items' => MenuItem::where('menu', $menu)->whereNull('parent_id')->with('children')->orderBy('position')->orderBy('id')->get(),
            'counts' => MenuItem::whereNull('parent_id')->selectRaw('menu, count(*) as total')->groupBy('menu')->pluck('total', 'menu'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['position'] = (int) MenuItem::where('menu', $data['menu'])->where('parent_id', $data['parent_id'])->max('position') + 1;
        $item = MenuItem::create($data);

        ActivityLog::record('menus.created', "Added \"{$item->label}\" to the {$this->menuName($item)}", $item, $item->label);

        return $this->backTo($item->menu, 'Added. It’s on the site now.');
    }

    public function update(Request $request, MenuItem $item): RedirectResponse
    {
        $item->update($this->validated($request, $item));

        ActivityLog::record('menus.updated', "Changed \"{$item->label}\" in the {$this->menuName($item)}", $item, $item->label);

        return $this->backTo($item->menu, 'Saved.');
    }

    /** Swaps the link with the one above or below it. */
    public function move(Request $request, MenuItem $item): RedirectResponse
    {
        $siblings = MenuItem::where('menu', $item->menu)->where('parent_id', $item->parent_id)->orderBy('position')->orderBy('id')->get()->values();
        $from = $siblings->search(fn (MenuItem $sibling) => $sibling->is($item));
        $to = $request->input('direction') === 'up' ? $from - 1 : $from + 1;

        if ($to >= 0 && $to < $siblings->count()) {
            $order = $siblings->all();
            [$order[$from], $order[$to]] = [$order[$to], $order[$from]];
            foreach ($order as $position => $sibling) {
                $sibling->position !== $position && $sibling->update(['position' => $position]);
            }
        }

        return $this->backTo($item->menu);
    }

    public function destroy(MenuItem $item): RedirectResponse
    {
        $item->delete();

        ActivityLog::record('menus.deleted', "Removed \"{$item->label}\" from the {$this->menuName($item)}", null, $item->label);

        return $this->backTo($item->menu, $item->parent_id === null && MenuItem::MENUS[$item->menu][2] ? 'Removed, with the links under it.' : 'Removed.');
    }

    public function reset(string $menu): RedirectResponse
    {
        abort_unless(array_key_exists($menu, MenuItem::MENUS), 404);
        MenuItem::restoreDefaults($menu);

        ActivityLog::record('menus.reset', 'Put the '.MenuItem::MENUS[$menu][0].' back to how it started');

        return $this->backTo($menu, 'The menu is back to how it started.');
    }

    private function validated(Request $request, ?MenuItem $item = null): array
    {
        $menu = $item->menu ?? $request->input('menu');
        $nests = MenuItem::MENUS[$menu][2] ?? false;
        $parentId = $item ? $item->parent_id : $request->input('parent_id');

        // Footer column headings are just text; every other item needs somewhere to go.
        $heading = $nests && blank($parentId);

        // Each row's edit form has its own error bag, so a mistake shows on that row only.
        $data = $request->validateWithBag($item ? "item{$item->id}" : 'default', [
            'menu' => $item ? ['prohibited'] : ['required', Rule::in(array_keys(MenuItem::MENUS))],
            'parent_id' => $item ? ['prohibited'] : ['nullable', Rule::exists('menu_items', 'id')->where('menu', $menu)->whereNull('parent_id')],
            'label' => ['required', 'string', 'max:60'],
            'url' => [$heading ? 'nullable' : 'required', 'string', 'max:500', 'regex:~^(/|#|https?://|mailto:|tel:)~i'],
            'active_on' => ['nullable', 'string', 'max:255'],
            'new_tab' => ['nullable', 'boolean'],
            'visible' => ['nullable', 'boolean'],
        ], [
            'url.required' => 'Add where the link goes.',
            'url.regex' => 'Start with / for a page on this site (like /play), or https:// for another site.',
        ]);

        return [
            ...collect($data)->except(['menu', 'parent_id'])->all(),
            ...($item ? [] : ['menu' => $menu, 'parent_id' => $nests ? ($parentId ?: null) : null]),
            'url' => $heading ? null : trim($data['url']),
            'active_on' => collect(explode(',', (string) ($data['active_on'] ?? '')))->map(fn ($path) => trim($path, " /"))->filter()->implode(', ') ?: null,
            'new_tab' => $request->boolean('new_tab'),
            // The forms send a hidden 0 before each tick box, so an unticked box arrives as false.
            'visible' => $request->boolean('visible', true),
        ];
    }

    private function menuName(MenuItem $item): string
    {
        return strtolower(MenuItem::MENUS[$item->menu][0]);
    }

    private function backTo(string $menu, ?string $status = null): RedirectResponse
    {
        $redirect = redirect()->route('admin.menus', ['menu' => $menu]);

        return $status ? $redirect->with('status', $status) : $redirect;
    }
}
