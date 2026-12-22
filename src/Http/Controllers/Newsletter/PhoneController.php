<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\NewsletterPhone;
use Creopse\Creopse\Traits\ManagesSubscribers;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PhoneController extends Controller
{
    use ManagesSubscribers;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->sendResponse(NewsletterPhone::latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $manager = $this->managesContent($request);
        $rules = ['required', 'phone', 'max:255'];

        if ($invalid = $this->invalid($request, ['phone' => $manager ? [...$rules, 'unique:newsletter_phones'] : $rules])) {
            return $invalid;
        }

        $phone = NewsletterPhone::firstOrCreate(['phone' => $request->input('phone')]);

        // The same answer whether they were already subscribed or not: a
        // visitor could otherwise find out who is
        return $this->sendResponse(
            $manager ? $phone : ['phone' => $phone->phone],
            ResponseStatusCode::CREATED,
            'Newsletter phone created successfully'
        );
    }

    /**
     * Add a list of phone numbers at once.
     */
    public function import(Request $request)
    {
        return $this->invalid($request, ['phones' => ['required', 'array', 'max:10000']])
            ?? $this->importInto(NewsletterPhone::class, 'phone', 'phone', $request->input('phones'));
    }

    /**
     * Display the specified resource.
     */
    public function show(NewsletterPhone $phone)
    {
        return $this->sendResponse($phone);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, NewsletterPhone $phone)
    {
        $rules = ['required', 'phone', 'max:255', Rule::unique('newsletter_phones')->ignore($phone->id)];

        if ($invalid = $this->invalid($request, ['phone' => $rules])) {
            return $invalid;
        }

        $phone->update($request->only('phone'));

        return $this->sendResponse(
            $phone,
            ResponseStatusCode::OK,
            'Newsletter phone updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(NewsletterPhone $phone)
    {
        $phone->delete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'Newsletter phone deleted successfully'
        );
    }
}
