<?php

namespace Creopse\Creopse\Http\Controllers\Newsletter;

use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Mail\NewsletterMail;
use Creopse\Creopse\Models\NewsletterCampaign;
use Creopse\Creopse\Models\NewsletterDelivery;
use Creopse\Creopse\Services\NewsletterSender;
use Creopse\Creopse\Traits\ManagesSubscribers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class CampaignController extends Controller
{
    use ManagesSubscribers;

    private const FIELDS = ['title', 'subject', 'content', 'raw_content', 'recipients'];

    private const RULES = [
        'title' => ['required', 'string', 'max:255'],
        'subject' => ['required', 'string', 'max:255'],
        'content' => ['required', 'string'],
        'raw_content' => ['required', 'string'],
        'recipients' => ['required', 'array', 'min:1'],
        'recipients.*' => ['string', 'max:255'],
    ];

    /**
     * How long a request goes on sending, once it has answered.
     */
    private const SECONDS_AFTER_RESPONSE = 20;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // The page asks again while a campaign is being sent. It then goes on
        // even where the scheduler does not run
        if (NewsletterDelivery::where('status', NewsletterDelivery::PENDING)->exists()) {
            $this->sendAfterResponse();
        }

        return $this->sendResponse(
            NewsletterCampaign::with(['sends' => fn ($query) => $query->withProgress()->latest('id')])->get()
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        if ($invalid = $this->invalid($request, self::RULES)) {
            return $invalid;
        }

        $campaign = NewsletterCampaign::create($request->only(self::FIELDS));

        return $this->sendResponse(
            $campaign->loadProgress(),
            ResponseStatusCode::CREATED,
            'Newsletter campaign created successfully'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(NewsletterCampaign $campaign)
    {
        return $this->sendResponse($campaign->loadProgress());
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, NewsletterCampaign $campaign)
    {
        // Half of the subscribers would receive another message
        if ($campaign->isSending()) {
            return $this->alreadySending();
        }

        $rules = array_map(fn (array $rules) => ['sometimes', ...$rules], self::RULES);

        if ($invalid = $this->invalid($request, $rules)) {
            return $invalid;
        }

        $campaign->update($request->only(self::FIELDS));

        return $this->sendResponse(
            $campaign->loadProgress(),
            ResponseStatusCode::OK,
            'Newsletter campaign updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(NewsletterCampaign $campaign)
    {
        $campaign->delete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'Newsletter campaign deleted successfully'
        );
    }

    /**
     * Send the campaign to its recipients, in the background.
     */
    public function send(Request $request, NewsletterCampaign $campaign, NewsletterSender $sender)
    {
        // Two clicks must not make two sends
        return Cache::lock("creopse-newsletter-launch-{$campaign->id}", 60)->get(function () use ($request, $campaign, $sender) {
            if ($campaign->isSending()) {
                return $this->alreadySending();
            }

            if (! $sender->launch($campaign, $request->boolean('only_missing'))) {
                return $this->sendResponse(
                    null,
                    ResponseStatusCode::UNPROCESSABLE_ENTITY,
                    'No recipient is still subscribed',
                    ResponseErrorCode::NEWSLETTER_NO_RECIPIENT
                );
            }

            $this->sendAfterResponse();

            return $this->sendResponse($campaign->loadProgress(), ResponseStatusCode::OK, 'Newsletter campaign launched');
        }) ?: $this->alreadySending();
    }

    /**
     * Do not send the messages that have not left yet.
     */
    public function stop(NewsletterCampaign $campaign)
    {
        NewsletterDelivery::whereIn('newsletter_send_id', $campaign->sends()->select('id'))
            ->where('status', NewsletterDelivery::PENDING)
            ->update(['status' => NewsletterDelivery::STOPPED]);

        return $this->sendResponse($campaign->loadProgress(), ResponseStatusCode::OK, 'Newsletter campaign stopped');
    }

    /**
     * Send the campaign to the person who writes it, to see it in a mailbox.
     */
    public function test(Request $request, NewsletterCampaign $campaign)
    {
        try {
            Mail::to($request->user()->email)->send(new NewsletterMail($campaign));
        } catch (Throwable $e) {
            Log::error("The test of newsletter campaign {$campaign->id} failed: {$e->getMessage()}");

            return $this->sendResponse(null, ResponseStatusCode::SERVICE_UNAVAILABLE, 'Email not sent');
        }

        return $this->sendResponse(['email' => $request->user()->email], ResponseStatusCode::OK, 'Test sent');
    }

    private function sendAfterResponse(): void
    {
        dispatch(fn () => app(NewsletterSender::class)->run(self::SECONDS_AFTER_RESPONSE))->afterResponse();
    }

    private function alreadySending()
    {
        return $this->sendResponse(
            null,
            ResponseStatusCode::CONFLICT,
            'The campaign is being sent',
            ResponseErrorCode::NEWSLETTER_ALREADY_SENDING
        );
    }
}
