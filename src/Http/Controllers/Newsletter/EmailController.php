<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Models\NewsletterEmail;
use Creopse\Creopse\Services\NewsletterConfirmation;
use Creopse\Creopse\Traits\ManagesSubscribers;
use Creopse\Creopse\Traits\ShowsNewsletterPage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailController extends Controller
{
    use ManagesSubscribers, ShowsNewsletterPage;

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

        // Those who manage the newsletter answer for what they add
        $asks = ! $manager && NewsletterConfirmation::isRequired();
        $email = NewsletterEmail::firstOrCreate(
            ['email' => $request->input('email')],
            ['confirmation_sent_at' => $asks ? now() : null],
        );

        // New, still waiting, or someone who had left and comes back
        if ($email->wasRecentlyCreated || ! $email->isSubscribed()) {
            $asks
                ? NewsletterConfirmation::ask($email, $this->visitorLocale($request))
                : $email->update(['unsubscribed_at' => null, 'confirmation_sent_at' => null]);
        }

        // The same answer whether they were already subscribed or not: a
        // visitor could otherwise find out who is
        return $this->sendResponse(
            $manager ? $email : ['email' => $email->email, 'needs_confirmation' => $asks],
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
