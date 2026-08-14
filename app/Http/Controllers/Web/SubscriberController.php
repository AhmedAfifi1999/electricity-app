<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\Request;

class SubscriberController extends Controller
{
    /** مكان إضافة المستخدمين (المشتركين) وعرضهم */
    public function index()
    {
        $subscribers = Subscriber::withCount('meterReadings')->orderBy('name')->get();

        return view('subscribers.index', compact('subscribers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'meter_number' => 'nullable|string|max:255',
        ]);

        Subscriber::create($data);

        return redirect()->route('subscribers.index')->with('success', 'تمت إضافة المشترك بنجاح.');
    }

    public function toggleActive(Subscriber $subscriber)
    {
        $subscriber->update(['is_active' => ! $subscriber->is_active]);

        return redirect()->route('subscribers.index')->with('success', 'تم تحديث حالة المشترك.');
    }
}
