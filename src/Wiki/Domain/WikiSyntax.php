<?php

declare(strict_types=1);

namespace App\Wiki\Domain;

final class WikiSyntax
{
    public const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';
    public const int SLUG_MAX_LENGTH = 100;
    public const string BLOCK_ID = '[A-Za-z0-9-]{3,32}';
    public const string BLOCK_ID_PATTERN = '/^' . self::BLOCK_ID . '$/D';
    public const int TITLE_MAX_LENGTH = 200;
    public const int PREVIEW_MAX_LENGTH = 120;
    public const string CONTENT_HASH_PATTERN = '/^[0-9a-f]{16}$/D';
}
