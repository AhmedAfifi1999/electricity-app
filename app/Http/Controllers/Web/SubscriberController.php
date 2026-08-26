<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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

        try {
            Subscriber::create($data);
        } catch (\Throwable $e) {
            Log::error('فشل إضافة مشترك: ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'تعذّرت إضافة المشترك: ' . $e->getMessage())->withInput();
        }

        return redirect()->route('subscribers.index')->with('success', 'تمت إضافة المشترك بنجاح.');
    }

    public function toggleActive(Subscriber $subscriber)
    {
        try {
            $subscriber->update(['is_active' => ! $subscriber->is_active]);
        } catch (\Throwable $e) {
            Log::error('فشل تغيير حالة المشترك #' . $subscriber->id . ': ' . $e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'تعذّر تحديث حالة المشترك: ' . $e->getMessage());
        }

        return redirect()->route('subscribers.index')->with('success', 'تم تحديث حالة المشترك.');
    }
}
