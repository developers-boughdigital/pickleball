<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PaddleBrand;
use App\Models\PaddleShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Gear > Brands and shops: both short lists, edited in place on one page. */
class GearBrandController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:gear.view', only: ['index']),
            new Middleware('permission:gear.update', only: ['storeBrand', 'updateBrand', 'storeShop', 'updateShop']),
            new Middleware('permission:gear.delete', only: ['destroyBrand', 'destroyShop']),
        ];
    }

    public function index(): View
    {
        return view('admin.gear.brands', [
            'brands' => PaddleBrand::withCount('paddles')->orderBy('name')->get(),
            'shops' => PaddleShop::with('brand')->withCount('prices')->orderBy('name')->get(),
        ]);
    }

    public function storeBrand(Request $request): RedirectResponse
    {
        $brand = PaddleBrand::create($this->brandData($request, 'newBrand'));
        ActivityLog::record('gear.brand.created', "Added paddle brand {$brand->name}", $brand, $brand->name);

        return redirect()->route('admin.gear.brands')->with('status', "Added {$brand->name}.");
    }

    public function updateBrand(Request $request, PaddleBrand $brand): RedirectResponse
    {
        $brand->update($this->brandData($request, "brand{$brand->id}", $brand));
        ActivityLog::record('gear.brand.updated', "Updated paddle brand {$brand->name}", $brand, $brand->name);

        return redirect()->route('admin.gear.brands')->with('status', "Saved {$brand->name}.");
    }

    public function destroyBrand(PaddleBrand $brand): RedirectResponse
    {
        if ($brand->paddles()->exists()) {
            return back()->with('error', "{$brand->name} still has paddles. Delete or move them first.");
        }
        $brand->delete();
        ActivityLog::record('gear.brand.deleted', "Deleted paddle brand {$brand->name}", subjectLabel: $brand->name);

        return redirect()->route('admin.gear.brands')->with('status', "Deleted {$brand->name}.");
    }

    public function storeShop(Request $request): RedirectResponse
    {
        $shop = PaddleShop::create($this->shopData($request, 'newShop'));
        ActivityLog::record('gear.shop.created', "Added paddle shop {$shop->name}", $shop, $shop->name);

        return redirect()->to(route('admin.gear.brands').'#shops')->with('status', "Added {$shop->name}.");
    }

    public function updateShop(Request $request, PaddleShop $shop): RedirectResponse
    {
        $shop->update($this->shopData($request, "shop{$shop->id}", $shop));
        ActivityLog::record('gear.shop.updated', "Updated paddle shop {$shop->name}", $shop, $shop->name);

        return redirect()->to(route('admin.gear.brands').'#shops')->with('status', "Saved {$shop->name}.");
    }

    public function destroyShop(PaddleShop $shop): RedirectResponse
    {
        // Its prices go with it (the table cascades).
        $shop->delete();
        ActivityLog::record('gear.shop.deleted', "Deleted paddle shop {$shop->name}", subjectLabel: $shop->name);

        return redirect()->to(route('admin.gear.brands').'#shops')->with('status', "Deleted {$shop->name} and its prices.");
    }

    private function brandData(Request $request, string $bag, ?PaddleBrand $brand = null): array
    {
        $data = $request->validateWithBag($bag, [
            'name' => ['required', 'string', 'max:80', Rule::unique('paddle_brands')->ignore($brand?->id)],
            'origin' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'url', 'max:255'],
            'is_australian' => ['nullable', 'boolean'],
        ]);

        return [...$data, 'is_australian' => (bool) ($data['is_australian'] ?? false)];
    }

    private function shopData(Request $request, string $bag, ?PaddleShop $shop = null): array
    {
        return $request->validateWithBag($bag, [
            'name' => ['required', 'string', 'max:80', Rule::unique('paddle_shops')->ignore($shop?->id)],
            'brand_id' => ['nullable', 'exists:paddle_brands,id'],
            'location' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:255'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'promo_text' => ['nullable', 'string', 'max:120'],
        ]) + ['brand_id' => null, 'location' => null, 'website' => null, 'promo_code' => null, 'promo_text' => null];
    }
}
