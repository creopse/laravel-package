<?php

use Creopse\Creopse\Enums\NewsArticleStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Models\NewsArticle;
use Creopse\Creopse\Models\NewsTag;
use Creopse\Creopse\Models\User;
use Laravel\Sanctum\Sanctum;

function writtenArticle(string $title, string $content): NewsArticle
{
    return NewsArticle::create([
        'title' => json_encode(['fr' => $title, 'en' => 'A title'], JSON_UNESCAPED_UNICODE),
        'summary' => json_encode(['fr' => 'Un résumé'], JSON_UNESCAPED_UNICODE),
        'content' => json_encode(['fr' => $content], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'status' => NewsArticleStatus::PUBLISHED->value,
    ]);
}

function foundArticles(string $search): array
{
    return test()->getJson('/api/news-articles?'.http_build_query(['pageSize' => 10, 'query' => $search]))
        ->assertOk()->json('data.articles.*.id');
}

it('searches what a reader sees, not the code behind it', function () {
    $wood = writtenArticle('Le bois', '<p class="wide">Travailler le <strong>chêne</strong> à l&#39;atelier</p>');
    $code = writtenArticle('Le HTML', '<p>La balise strong met en gras</p>');

    expect(foundArticles('strong'))->toBe([$code->id])
        ->and(foundArticles('wide'))->toBe([])
        ->and(foundArticles('fr'))->toBe([])
        ->and(foundArticles('CHÊNE'))->toBe([$wood->id])
        ->and(foundArticles('atelier bois'))->toBe([$wood->id]);
});

it('finds an article by its title in any language', function () {
    $article = writtenArticle('Le bois', '<p>Texte</p>');

    expect($this->getJson('/api/news-articles/search/title')->assertOk()->json('data.*.id'))->toBe([$article->id])
        ->and($this->getJson('/api/news-articles/search/fr')->assertOk()->json('data'))->toBe([])
        ->and($this->getJson('/api/news-articles/search/texte')->assertOk()->json('data'))->toBe([]);
});

it('keeps the quotes of a new tag, and uses a known one again', function () {
    $known = NewsTag::create(['name' => '{ "en": "Event", "fr": "Événement" }']);
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionList::MANAGE_NEWS->value);
    Sanctum::actingAs($user, ['*']);
    $article = writtenArticle('Le bois', '<p>Texte</p>');

    foreach ([1, 2] as $time) {
        $this->putJson("/api/news-articles/{$article->id}", ['tags' => [$known->id, 'Événement', 'Dit "Le Grand"', '2026']])->assertOk();
    }

    $names = $article->tags()->orderBy('news_tags.id')->pluck('name')->map(fn (string $name) => json_decode($name, true)['fr']);

    expect($names->all())->toBe(['Événement', 'Dit "Le Grand"', '2026'])
        ->and(NewsTag::count())->toBe(3);
});
