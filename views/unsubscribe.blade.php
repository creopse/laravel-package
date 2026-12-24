@include('creopse::newsletter-page', [
    'title' => __('creopse::newsletter.unsubscribe'),
    'text' => $done ? __('creopse::newsletter.done') : __('creopse::newsletter.confirm'),
    'action' => $done ? null : $action,
])
