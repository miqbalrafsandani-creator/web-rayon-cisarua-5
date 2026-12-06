<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $events = Event::query()
            ->when(! $request->user()?->isAdmin(), fn ($query) => $query->where('is_published', true))
            ->latest('starts_at')
            ->paginate(10);

        return view('events.index', compact('events'));
    }

    public function create(): View
    {
        return view('events.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->mergeDateAndTimeIntoStartsAt($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,xlsx,xls,csv,ods', 'max:10240'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('banner')) {
            $data['banner_path'] = $request->file('banner')->store('events', 'public');
        }
        if ($request->hasFile('attachment')) {
            $attachment = $request->file('attachment');
            $data['attachment_path'] = $attachment->store('events/attachments', 'public');
            $data['attachment_name'] = $attachment->getClientOriginalName();
        }

        $data['created_by'] = $request->user()->id;
        $data['is_published'] = $request->has('is_published') ? $request->boolean('is_published') : true;
        unset($data['banner'], $data['attachment']);

        Event::create($data);

        return to_route('events.index')->with('success', 'Event berhasil ditambahkan.');
    }

    public function show(Request $request, Event $event): View
    {
        abort_unless($event->is_published || $request->user()?->isAdmin(), 404);

        return view('events.show', compact('event'));
    }

    public function edit(Event $event): View
    {
        return view('events.edit', compact('event'));
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $this->mergeDateAndTimeIntoStartsAt($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,doc,docx,xlsx,xls,csv,ods', 'max:10240'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('banner')) {
            if ($event->banner_path) {
                Storage::disk('public')->delete($event->banner_path);
            }
            $data['banner_path'] = $request->file('banner')->store('events', 'public');
        }
        if ($request->hasFile('attachment')) {
            if ($event->attachment_path) {
                Storage::disk('public')->delete($event->attachment_path);
            }
            $attachment = $request->file('attachment');
            $data['attachment_path'] = $attachment->store('events/attachments', 'public');
            $data['attachment_name'] = $attachment->getClientOriginalName();
        }

        $data['is_published'] = $request->boolean('is_published');
        unset($data['banner'], $data['attachment']);
        $event->update($data);

        return to_route('events.index')->with('success', 'Event berhasil diperbarui.');
    }

    public function downloadAttachment(Request $request, Event $event): StreamedResponse
    {
        abort_unless($event->is_published || $request->user()?->isAdmin(), 404);
        abort_unless($event->attachment_path && Storage::disk('public')->exists($event->attachment_path), 404);

        $event->downloads()->firstOrCreate(['user_id' => $request->user()->id]);

        return Storage::disk('public')->download($event->attachment_path, $event->attachment_name ?? basename($event->attachment_path));
    }

    public function destroy(Event $event): RedirectResponse
    {
        if ($event->banner_path) {
            Storage::disk('public')->delete($event->banner_path);
        }
        if ($event->attachment_path) {
            Storage::disk('public')->delete($event->attachment_path);
        }
        $event->downloads()->delete();
        $event->delete();

        return to_route('events.index')->with('success', 'Event berhasil dihapus.');
    }

    private function mergeDateAndTimeIntoStartsAt(Request $request): void
    {
        if (! $request->filled('starts_at') && $request->filled('event_date')) {
            $time = $request->filled('event_time') ? $request->string('event_time')->toString() : '08:00';
            $request->merge([
                'starts_at' => Carbon::parse($request->string('event_date')->toString().' '.$time)->format('Y-m-d H:i:s'),
            ]);
        }
    }
}
