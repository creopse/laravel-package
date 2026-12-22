<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Traits\ManagesSubscribers;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailController extends Controller
{
    use ManagesSubscribers;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->sendResponse(NewsletterEmail::latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $manager = $this->managesContent($request);
        $rules = ['required', 'email', 'max:255'];

        if ($invalid = $this->invalid($request, ['email' => $manager ? [...$rules, 'unique:newsletter_emails'] : $rules])) {
            return $invalid;
        }

        $email = NewsletterEmail::firstOrCreate(['email' => $request->input('email')]);

        // Someone who had left, and comes back through the form
        if ($email->unsubscribed_at) {
            $email->update(['unsubscribed_at' => null]);
        }

        // The same answer whether they were already subscribed or not: a
        // visitor could otherwise find out who is
        return $this->sendResponse(
            $manager ? $email : ['email' => $email->email],
            ResponseStatusCode::CREATED,
            'Newsletter email created successfully'
        );
    }

    /**
     * Add a list of addresses at once.
     */
    public function import(Request $request)
    {
        return $this->invalid($request, ['emails' => ['required', 'array', 'max:10000']])
            ?? $this->importInto(NewsletterEmail::class, 'email', 'email', $request->input('emails'));
    }

    /**
     * Display the specified resource.
     */
    public function show(NewsletterEmail $email)
    {
        return $this->sendResponse($email);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, NewsletterEmail $email)
    {
        $rules = ['required', 'email', 'max:255', Rule::unique('newsletter_emails')->ignore($email->id)];

        if ($invalid = $this->invalid($request, ['email' => $rules])) {
            return $invalid;
        }

        $email->update($request->only('email'));

        return $this->sendResponse(
            $email,
            ResponseStatusCode::OK,
            'Newsletter email updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(NewsletterEmail $email)
    {
        $email->delete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'Newsletter email deleted successfully'
        );
    }
}
