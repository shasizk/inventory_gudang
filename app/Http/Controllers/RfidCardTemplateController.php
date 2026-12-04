<?php

namespace App\Http\Controllers;

use App\Models\RfidCardTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RfidCardTemplateController extends Controller
{
    public function index(): View
    {
        return view('pages.users.card-templates.index', [
            'templates' => RfidCardTemplate::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fonts = ['Barlow Semi Condensed', 'Barlow', 'Arial', 'sans-serif'];
        $weights = [400, 500, 600, 700];
        $alignments = ['left', 'center', 'right'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],

            'layout.photo.shape' => ['required', Rule::in(['circle', 'rect'])],
            'layout.photo.x' => ['required', 'numeric', 'between:0,100'],
            'layout.photo.y' => ['required', 'numeric', 'between:0,100'],
            'layout.photo.width' => ['required', 'numeric', 'between:1,100'],
            'layout.photo.height' => ['required', 'numeric', 'between:1,100'],

            'layout.name.x' => ['required', 'numeric', 'between:0,100'],
            'layout.name.y' => ['required', 'numeric', 'between:0,100'],
            'layout.name.font_size' => ['required', 'integer', 'between:8,64'],
            'layout.name.color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'layout.name.font_family' => ['required', Rule::in($fonts)],
            'layout.name.font_weight' => ['required', Rule::in($weights)],
            'layout.name.align' => ['required', Rule::in($alignments)],

            'layout.role.x' => ['required', 'numeric', 'between:0,100'],
            'layout.role.y' => ['required', 'numeric', 'between:0,100'],
            'layout.role.font_size' => ['required', 'integer', 'between:8,64'],
            'layout.role.color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'layout.role.font_family' => ['required', Rule::in($fonts)],
            'layout.role.font_weight' => ['required', Rule::in($weights)],
            'layout.role.align' => ['required', Rule::in($alignments)],
        ]);

        $imagePath = $request->file('image')->store('card-templates', 'public');

        RfidCardTemplate::create([
            'name' => $data['name'],
            'image_path' => $imagePath,
            'layout' => $data['layout'],
        ]);

        return redirect()
            ->route('card-templates.index')
            ->with('success', 'Template kartu berhasil diunggah.');
    }
}