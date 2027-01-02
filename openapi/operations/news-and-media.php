<?php

use Creopse\Creopse\Tests\Support\OpenApi\Crud;

$article = [
    'title' => 'text',
    'content' => 'text',
    'featuredImage' => 'string # Path in the media library',
    'status' => 'int # 1 draft, 2 pending, 3 published, 4 trash',
    'allowComments' => 'bool',
    'isHeadline' => 'bool',
    'summary?' => 'text',
    'legend?' => 'text?',
    'publishedAt?' => 'date-time-text?',
    'authorId?' => 'int?',
    'publisherId?' => 'int?',
    'categories?' => '[int]',
    'tags?' => '[any] # Ids, or names of tags to create',
];
$category = ['name' => 'text', 'isActive' => 'bool', 'description?' => 'text?', 'parentId?' => 'int?', 'image?' => 'string?', 'color?' => 'string?', 'position?' => 'int?'];
$tag = ['name' => 'text', 'isActive' => 'bool', 'description?' => 'text?'];
$comment = ['name?' => 'string?', 'email?' => 'string?', 'content' => 'string', 'articleId' => 'int'];
$video = [
    'title' => 'text',
    'path' => 'string # Path in the media library, or address of a YouTube video',
    'source?' => 'enum(self-hosted|youtube)',
    'displayType?' => 'enum(vertical|horizontal)',
    'isVisible?' => 'bool',
    'description?' => 'text?',
    'thumbnail?' => 'string?',
    'foreignId?' => 'string?',
    'userMetadata?' => 'any',
    'publisherId?' => 'int?',
    'publishedAt?' => 'date-time-text?',
    'categories?' => '[int]',
];
$ad = ['pid' => 'string # The ad space', 'title' => 'string', 'content' => 'string', 'display' => 'bool', 'description?' => 'string?', 'data?' => 'any', 'broadcastStart?' => 'date-time-text?', 'broadcastEnd?' => 'date-time-text?'];
$space = ['id' => 'string', 'contentType' => 'enum(image|video)', 'reusable' => 'bool', 'contentSize?' => 'string?', 'params?' => 'any'];
$upload = ['file' => 'file', 'filename?' => 'string', 'folder?' => 'string', 'additionalMetadata?' => 'json'];

return [
    'News' => [
        'GET /news-articles' => [
            'The articles that the caller can read',
            'The published ones, and also the others for who manages the news. The filters need `pageSize`.',
            'query' => [
                'status' => 'int # 1 draft, 2 pending, 3 published, 4 trash, 10 those of the caller',
                'isVisible' => 'bool # With `status=3`, leaves out those dated in the future',
                'isHeadline' => 'bool',
                'categories' => '[int]',
                'tags' => '[int]',
                'months' => '[string] # `2027-01`',
                'inRandomOrder' => 'bool',
                ...Crud::SEARCH,
            ],
            'returns' => 'list(articles:@NewsArticle)',
        ],
        'GET /news-articles/{news_article}' => ['An article', 'returns' => '@NewsArticle'],
        'POST /news-articles' => ['Create an article', 'body' => $article, 'status' => 201, 'returns' => '@NewsArticle'],
        'PUT /news-articles/{news_article}' => [
            'Change an article',
            'body' => [...Crud::optional($article), 'slug?' => 'string', 'baseUpdatedAt?' => 'datetime? # The `updatedAt` the change starts from. If the content has changed since, the answer is 409', 'draftRevision?' => 'int? # Deletes this draft once the change is saved'],
            'returns' => '@NewsArticle',
            'errors' => [409 => '`content/changed`: the content has changed since `baseUpdatedAt`'],
        ],
        ...Crud::trash('/news-articles/{news_article}', '{newsArticle}', 'article', 'NewsArticle'),
        'POST /news-articles/list' => ['Several articles, by id', 'body' => Crud::IDS, 'returns' => '[@NewsArticle]'],
        'GET /news-articles/search/{query?}' => ['Find articles by their title', 'returns' => '[@NewsArticle]'],
        'GET /news-articles/headlines/{limit?}' => ['The headlines, the newest first', 'returns' => '[@NewsArticle]'],
        'GET /news-articles/random/{limit?}' => ['Published articles in a random order', 'returns' => '[@NewsArticle]'],
        'GET /news-articles/categories' => ['The articles with their categories', 'returns' => '[@NewsArticle]'],
        'GET /news-articles/list/months' => ['The months that have articles', 'returns' => '[string]'],

        ...Crud::of('/news-categories/{news_category}', 'news category', 'NewsCategory', $category, isPaged: false),
        ...Crud::trash('/news-categories/{news_category}', '{newsCategory}', 'news category', 'NewsCategory'),
        'PUT /news-categories/position' => ['Order the news categories', 'body' => Crud::ORDER],
        'GET /news-categories/articles' => ['The news categories with their articles', 'returns' => '[@NewsCategory]'],
        'GET /news-categories/articles/{newsCategory?}' => ['A news category with its articles', 'returns' => '@NewsCategory'],

        ...Crud::of('/news-tags/{news_tag}', 'news tag', 'NewsTag', $tag, isPaged: false),
        ...Crud::trash('/news-tags/{news_tag}', '{newsTag}', 'news tag', 'NewsTag'),
        'GET /news-tags/articles' => ['The news tags with their articles', 'returns' => '[@NewsTag]'],
        'GET /news-tags/articles/{newsTag?}' => ['A news tag with its articles', 'returns' => '@NewsTag'],

        'GET /news-comments' => [
            'The comments that the caller can read',
            'query' => ['status' => 'enum(awaiting) # Only those that wait for an approval', 'sortBy' => 'enum(content|isActive)', 'sortDirection' => 'enum(asc|desc)', ...Crud::SEARCH],
            'returns' => 'list(comments:@NewsComment)',
        ],
        'GET /news-comments/{news_comment}' => ['A comment', 'returns' => '@NewsComment'],
        'POST /news-comments' => ['Comment an article', 'The signed-in account, if there is one, is the author.', 'body' => $comment, 'status' => 201, 'returns' => '@NewsComment'],
        'PUT /news-comments/{news_comment}' => ['Change or approve a comment', 'body' => [...Crud::optional($comment), 'isActive?' => 'bool'], 'returns' => '@NewsComment'],
        ...Crud::trash('/news-comments/{news_comment}', '{newsComment}', 'comment', 'NewsComment'),
    ],

    'Videos' => [
        'GET /video-items' => [
            'The videos',
            'query' => [
                'source' => 'enum(all|self-hosted|youtube)',
                'displayType' => 'enum(vertical|horizontal)',
                'isVisible' => 'bool',
                'categories' => 'string # Ids, separated by commas',
                'orderByPublishedAt' => 'bool # The last published first, and not the last added',
                ...Crud::SEARCH,
            ],
            'returns' => 'list(videoItems:@VideoItem)',
        ],
        'GET /video-items/{video_item}' => ['A video', 'returns' => '@VideoItem'],
        'POST /video-items' => [
            'Add a video',
            'With `source=youtube`, the title, the description and the thumbnail come from YouTube. This needs the YouTube API key in the settings.',
            'body' => $video,
            'status' => 201,
            'returns' => '@VideoItem',
            'errors' => [404 => '`request/params_missing`: no YouTube video has this address, or the key is not set', 409 => '`request/data_already_exists`', 503 => '`request/data_retrieval_failed`'],
        ],
        'PUT /video-items/{video_item}' => ['Change a video', 'body' => Crud::optional($video), 'returns' => '@VideoItem'],
        ...Crud::trash('/video-items/{video_item}', '{videoItem}', 'video', 'VideoItem'),
        'PUT /video-items/youtube/channel-videos' => ['Bring in the videos of the YouTube channel of the settings', 'errors' => [404 => '`request/params_missing`: the key or the channel is not set']],
        ...Crud::of('/video-categories/{video_category}', 'video category', 'VideoCategory', $category, isPaged: false),
        ...Crud::trash('/video-categories/{video_category}', '{videoCategory}', 'video category', 'VideoCategory'),
        'PUT /video-categories/position' => ['Order the video categories', 'body' => Crud::ORDER],
        'GET /video-categories/items' => ['The video categories with their videos', 'returns' => '[@VideoCategory]'],
        'GET /video-categories/items/{videoCategory?}' => ['A video category with its videos', 'returns' => '@VideoCategory'],
        'GET /video-settings' => ['The settings of the videos', 'returns' => '[@Setting]'],
        'PUT /video-settings' => ['Change the settings of the videos', 'body' => 'json # Values by key, such as `youtubeApiKey` and `youtubeChannelId`'],
    ],

    'Ads' => [
        ...Crud::of('/ads/{ad}', 'ad', 'Ad', $ad, isPaged: false),
        ...Crud::of('/ad-identifiers/{ad_identifier}', 'ad space', 'AdSpace', $space, isPaged: false),
    ],

    'Media library' => [
        'GET /media-files' => [
            'The files, the newest first',
            'The filters need `pageSize`.',
            'query' => [
                'type' => 'int # 1 document, 2 image, 3 video, 4 audio, 5 other, 10 trash',
                'minSize' => 'int # In bytes',
                'maxSize' => 'int # In bytes',
                'months' => '[string] # `2027-01`',
                'withoutAlt' => 'bool # Only the images without an alternative text',
                ...Crud::SEARCH,
            ],
            'returns' => 'list(mediaFiles:@MediaFile)',
        ],
        'GET /media-files/{mediaFile}' => ['A file', 'returns' => '@MediaFile'],
        'GET /media-files/{mediaFile}/download' => ['Download a file', 'returns' => 'file'],
        'GET /media-files/{mediaFile}/usages' => [
            'Where the site uses a file',
            'returns' => ['usages' => '[json]', 'total' => 'int', 'hidden' => 'int # Those that the account cannot open'],
        ],
        'POST /media-files/list' => ['Several files, by id', 'body' => Crud::IDS, 'returns' => '[@MediaFile]'],
        'POST /media-files/paths/list' => ['Several files, by path', 'body' => ['paths' => '[string]'], 'returns' => '[@MediaFile]'],
        'GET /media-files/search/{query?}' => ['Find files by name or title', 'returns' => '[@MediaFile]'],
        'GET /media-files/list/months' => ['The months that have files', 'returns' => '[string]'],
        'GET /media-files/upload/limits' => ['What can be uploaded', 'returns' => ['maxSize' => 'int # In bytes', 'blockedExtensions' => '[string]']],
        'POST /media-files/upload' => ['Upload a file', 'Refuses what a server could run or a browser show as a page, such as PHP or HTML.', 'body' => $upload, 'returns' => '@MediaFile'],
        'POST /media-files/replace/{mediaFile}' => ['Replace a file, without changing where it is used', 'body' => $upload, 'returns' => '@MediaFile'],
        'PUT /media-files/{mediaFile}' => ['Change the alternative text', 'body' => ['alt' => 'text?'], 'returns' => '@MediaFile'],
        'DELETE /media-files/{mediaFile}' => ['Move a file to the trash'],
        'PUT /media-files/restore/{mediaFile}' => ['Take a file out of the trash', 'returns' => '@MediaFile'],
        'DELETE /media-files/force/{mediaFile}' => ['Delete a file of the trash for good', 'errors' => [409 => 'The file is not in the trash']],
        'DELETE /media-files/force/all' => ['Empty the trash'],
        'POST /media-files/delete' => ['Delete a stored file by its path', 'The library keeps its record.', 'body' => ['path' => 'string'], 'returns' => '@StoredFile'],
    ],

    'Other files' => [
        'POST /file/upload' => ['Upload a file outside the media library', 'body' => ['file' => 'file'], 'returns' => '@StoredFile'],
        'POST /file/replace' => ['Replace a file', 'body' => ['file' => 'file', 'currentPath' => 'string'], 'returns' => '@StoredFile', 'errors' => [404 => 'No such file, or a file of the media library']],
        'POST /file/delete' => ['Delete a file', 'body' => ['path' => 'string'], 'returns' => '@StoredFile', 'errors' => [404 => 'No such file, or a file of the media library']],
        'POST /file/download' => ['Download a file', 'body' => ['path' => 'string'], 'returns' => 'file', 'errors' => [404 => 'No such file, or a file of the media library']],
        'POST /file/check' => ['Tell whether a file exists', 'body' => ['path' => 'string'], 'returns' => '@StoredFile', 'errors' => [404 => 'No such file, or a file of the media library']],
    ],
];
