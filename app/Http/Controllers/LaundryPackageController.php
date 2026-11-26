<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLaundryPackageRequest;
use App\Models\LaundryPackage;
use App\Models\SubscriptionPackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LaundryPackageController extends Controller
{
    public function index(): View
    {
        $laundryPackages = LaundryPackage::orderBy('name')->paginate(10, pageName: 'laundry_page');
        $subscriptionPackages = SubscriptionPackage::orderBy('name')->paginate(10, pageName: 'subscription_page');

        return view('catalog.packages.index', compact('laundryPackages', 'subscriptionPackages'));
    }

    public function store(StoreLaundryPackageRequest $request): RedirectResponse
    {
        LaundryPackage::create(array_merge($request->validated(), [
            'priority' => $request->input('priority', 'normal'),
            'clothes_allowed' => $request->filled('clothes_allowed') ? (int) $request->input('clothes_allowed') : null,
            'is_active' => $request->boolean('is_active', true),
        ]));

        return back()->with('status', 'Laundry package created.');
    }

    public function update(StoreLaundryPackageRequest $request, LaundryPackage $laundryPackage): RedirectResponse
    {
        $laundryPackage->update(array_merge($request->validated(), [
            'priority' => $request->input('priority', 'normal'),
            'clothes_allowed' => $request->filled('clothes_allowed') ? (int) $request->input('clothes_allowed') : null,
            'is_active' => $request->boolean('is_active', true),
        ]));

        return back()->with('status', 'Laundry package updated.');
    }

    public function destroy(LaundryPackage $laundryPackage): RedirectResponse
    {
        // Orders that used this package must keep pointing at it (their
        // receipts and history show its name), so a used package can't be
        // deleted -- the database would refuse it anyway and crash the page.
        $uses = DB::table('order_package_lines')->where('laundry_package_id', $laundryPackage->id)->distinct()->count('order_id');

        if ($uses > 0) {
            return back()->withErrors([
                'package' => "\"{$laundryPackage->name}\" is on {$uses} ".Str::plural('order', $uses).', so it can\'t be deleted. Edit it and untick Active to stop offering it.',
            ]);
        }

        $laundryPackage->delete();

        return back()->with('status', 'Laundry package removed.');
    }
}
