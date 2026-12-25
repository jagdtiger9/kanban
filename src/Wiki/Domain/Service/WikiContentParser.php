<?php

declare(strict_types=1);

namespace App\Wiki\Domain\Service;

use App\Wiki\Domain\Exception\InvalidWikiContentException;
use App\Wiki\Domain\ValueObject\WikiBlockData;
use App\Wiki\Domain\ValueObject\WikiDocument;
use App\Wiki\Domain\ValueObject\WikiLinkData;
use App\Wiki\Domain\WikiSyntax;

final class WikiContentParser
{
    public function parse(string $title, string $content): WikiDocument
    {
        $title = self::normalizeTitle($title);
        $content = rtrim(self::normalizeNewlines($content));
        [$blocks, $links] = $this->extractIndex($content);
        $fileContents = '# ' . $title . "\n" . ($content === '' ? '' : "\n" . $content . "\n");

        return new WikiDocument($title, $content, $fileContents, $blocks, $links);
    }

    public function parseFile(string $slug, string $fileContents): WikiDocument
    {
        [$title, $content] = self::splitFile($slug, self::normalizeNewlines($fileContents));
        $title = self::normalizeTitle($title);
        $content = rtrim($content);
        [$blocks, $links] = $this->extractIndex($content);

        return new WikiDocument($title, $content, $fileContents, $blocks, $links);
    }

    /**
     * @return array{list<WikiBlockData>, list<WikiLinkData>}
     */
    private function extractIndex(string $content): array
    {
        $rawLines = explode("\n", $content);
        $maskedContent = $this->maskCode($content);

        return [
            $this->extractBlocks($rawLines, explode("\n", $maskedContent)),
            $this->extractLinks($maskedContent),
        ];
    }

    /**
     * @param list<string> $rawLines
     * @param list<string> $maskedLines
     * @return list<WikiBlockData>
     */
    private function extractBlocks(array $rawLines, array $maskedLines): array
    {
        $blocks = [];
        $seen = [];
        $lineCount = count($rawLines);
        $i = 0;
        while ($i < $lineCount) {
            $maskedLine = $maskedLines[$i];
            if (trim($maskedLine) === '' || self::isIndentedCode($maskedLine)) {
                $i++;
                continue;
            }
            if (self::isRuleLine($maskedLine) || self::isHeadingLine($maskedLine)) {
                $i++;
                continue;
            }
            if (self::isQuoteLine($maskedLine)) {
                $rawParts = [];
                $maskedParts = [];
                while ($i < $lineCount && self::isQuoteLine($maskedLines[$i])) {
                    $rawParts[] = self::stripQuoteMarkers($rawLines[$i]);
                    $maskedParts[] = self::stripQuoteMarkers($maskedLines[$i]);
                    $i++;
                }
                $this->addBlock(implode("\n", $rawParts), implode("\n", $maskedParts), $blocks, $seen);
                continue;
            }
            if (self::isListLine($maskedLine)) {
                $rawParts = [self::stripListMarker($rawLines[$i])];
                $maskedParts = [self::stripListMarker($maskedLines[$i])];
                $i++;
                while (
                    $i < $lineCount
                    && trim($maskedLines[$i]) !== ''
                    && preg_match('/^\s+/', $maskedLines[$i]) === 1
                    && !self::isListLine($maskedLines[$i])
                    && !self::isQuoteLine($maskedLines[$i])
                ) {
                    $rawParts[] = $rawLines[$i];
                    $maskedParts[] = $maskedLines[$i];
                    $i++;
                }
                $this->addBlock(implode("\n", $rawParts), implode("\n", $maskedParts), $blocks, $seen);
                continue;
            }

            $rawParts = [];
            $maskedParts = [];
            while ($i < $lineCount) {
                $line = $maskedLines[$i];
                if (
                    trim($line) === ''
                    || self::isIndentedCode($line)
                    || self::isRuleLine($line)
                    || self::isHeadingLine($line)
                    || self::isQuoteLine($line)
                    || self::isListLine($line)
                ) {
                    break;
                }
                $rawParts[] = $rawLines[$i];
                $maskedParts[] = $line;
                $i++;
            }
            $this->addBlock(implode("\n", $rawParts), implode("\n", $maskedParts), $blocks, $seen);
        }

        return $blocks;
    }

    /**
     * @param list<WikiBlockData> $blocks
     * @param array<string, true> $seen
     */
    private function addBlock(string $rawText, string $maskedText, array &$blocks, array &$seen): void
    {
        if (preg_match('/(?:^|\s)\^(' . WikiSyntax::BLOCK_ID . ')\s*$/', $maskedText, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return;
        }
        $blockId = (string)$match[1][0];
        if (isset($seen[$blockId])) {
            throw new InvalidWikiContentException(sprintf('Duplicate block ID "%s"', $blockId));
        }
        $seen[$blockId] = true;
        $blocks[] = new WikiBlockData($blockId, self::previewText(substr($rawText, 0, (int)$match[0][1])));
    }

    private static function previewText(string $text): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', $text);
        $text = trim($collapsed ?? $text);
        if (mb_strlen($text, 'UTF-8') > WikiSyntax::PREVIEW_MAX_LENGTH) {
            $text = rtrim(mb_substr($text, 0, WikiSyntax::PREVIEW_MAX_LENGTH - 1, 'UTF-8')) . '…';
        }

        return $text;
    }

    /** @return list<WikiLinkData> */
    private function extractLinks(string $maskedContent): array
    {
        preg_match_all('/\[\[([^\[\]\n]*)\]\]/', $maskedContent, $matches);
        $links = [];
        $seen = [];
        foreach ($matches[1] as $inner) {
            $link = self::parseLink($inner);
            if ($link === null) {
                continue;
            }
            $key = ($link->targetSlug ?? '') . '#' . ($link->targetBlockId ?? '');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $links[] = $link;
        }

        return $links;
    }

    private static function parseLink(string $inner): ?WikiLinkData
    {
        $parts = explode('|', $inner, 2);
        $target = trim($parts[0]);
        if ($target === '') {
            return null;
        }
        if (str_starts_with($target, '#^')) {
            $blockId = substr($target, 2);

            return self::isBlockId($blockId) ? new WikiLinkData(null, $blockId) : null;
        }
        $hashPosition = strpos($target, '#');
        if ($hashPosition === false) {
            return self::isSlug($target) ? new WikiLinkData($target, null) : null;
        }
        $slug = substr($target, 0, $hashPosition);
        $fragment = substr($target, $hashPosition + 1);
        if (!self::isSlug($slug) || !str_starts_with($fragment, '^')) {
            return null;
        }
        $blockId = substr($fragment, 1);

        return self::isBlockId($blockId) ? new WikiLinkData($slug, $blockId) : null;
    }

    private static function isSlug(string $value): bool
    {
        return strlen($value) <= WikiSyntax::SLUG_MAX_LENGTH
            && preg_match(WikiSyntax::SLUG_PATTERN, $value) === 1;
    }

    private static function isBlockId(string $value): bool
    {
        return preg_match(WikiSyntax::BLOCK_ID_PATTERN, $value) === 1;
    }

    private function maskCode(string $content): string
    {
        $lines = explode("\n", $content);
        $fenceChar = null;
        $fenceLength = 0;
        foreach ($lines as $i => $line) {
            if ($fenceChar !== null) {
                $lines[$i] = str_repeat(' ', strlen($line));
                if (preg_match('/^ {0,3}' . preg_quote($fenceChar, '/') . '{' . $fenceLength . ',}[ \t]*$/', $line) === 1) {
                    $fenceChar = null;
                }
                continue;
            }
            if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $match) === 1) {
                $fenceChar = $match[1][0];
                $fenceLength = strlen($match[1]);
                $lines[$i] = str_repeat(' ', strlen($line));
                continue;
            }
            $lines[$i] = self::maskInlineCode($line);
        }

        return implode("\n", $lines);
    }

    private static function maskInlineCode(string $line): string
    {
        $masked = $line;
        $length = strlen($line);
        $i = 0;
        while ($i < $length) {
            if ($line[$i] !== '`') {
                $i++;
                continue;
            }
            $start = $i;
            while ($i < $length && $line[$i] === '`') {
                $i++;
            }
            $runLength = $i - $start;
            $end = self::findClosingBackticks($line, $i, $runLength);
            if ($end === null) {
                continue;
            }
            for ($k = $start; $k < $end; $k++) {
                $masked[$k] = '_';
            }
            $i = $end;
        }

        return $masked;
    }

    private static function findClosingBackticks(string $line, int $offset, int $runLength): ?int
    {
        $length = strlen($line);
        $j = $offset;
        while ($j < $length) {
            if ($line[$j] !== '`') {
                $j++;
                continue;
            }
            $runStart = $j;
            while ($j < $length && $line[$j] === '`') {
                $j++;
            }
            if ($j - $runStart === $runLength) {
                return $j;
            }
        }

        return null;
    }

    private static function isIndentedCode(string $line): bool
    {
        return preg_match('/^(?: {4}|\t)/', $line) === 1;
    }

    private static function isRuleLine(string $line): bool
    {
        return preg_match('/^ {0,3}([-*_])(?:[ \t]*\1){2,}[ \t]*$/', $line) === 1;
    }

    private static function isHeadingLine(string $line): bool
    {
        return preg_match('/^ {0,3}#{1,6}(?:[ \t]|$)/', $line) === 1;
    }

    private static function isQuoteLine(string $line): bool
    {
        return preg_match('/^ {0,3}>/', $line) === 1;
    }

    private static function isListLine(string $line): bool
    {
        return preg_match('/^ {0,3}(?:[-*+]|\d{1,9}[.)])[ \t]+/', $line) === 1;
    }

    private static function stripQuoteMarkers(string $line): string
    {
        return preg_replace('/^ {0,3}(?:> ?)+/', '', $line) ?? $line;
    }

    private static function stripListMarker(string $line): string
    {
        return preg_replace('/^ {0,3}(?:[-*+]|\d{1,9}[.)])[ \t]+/', '', $line) ?? $line;
    }

    /**
     * @return array{string, string}
     */
    private static function splitFile(string $slug, string $normalized): array
    {
        if (str_starts_with($normalized, '# ')) {
            $eol = strpos($normalized, "\n");
            $firstLine = $eol === false ? $normalized : substr($normalized, 0, $eol);
            $title = trim(substr($firstLine, 2));
            if ($title !== '') {
                $rest = $eol === false ? '' : substr($normalized, $eol + 1);
                if (str_starts_with($rest, "\n")) {
                    $rest = substr($rest, 1);
                }

                return [$title, $rest];
            }
        }

        return [ucfirst(str_replace('-', ' ', $slug)), $normalized];
    }

    private static function normalizeTitle(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            throw new \InvalidArgumentException('Wiki title must not be blank');
        }
        if (preg_match('/[\r\n]/', $title) === 1) {
            throw new \InvalidArgumentException('Wiki title must be a single line');
        }
        if (mb_strlen($title, 'UTF-8') > WikiSyntax::TITLE_MAX_LENGTH) {
            throw new \InvalidArgumentException('Wiki title must not exceed 200 characters');
        }

        return $title;
    }

    private static function normalizeNewlines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }
}
