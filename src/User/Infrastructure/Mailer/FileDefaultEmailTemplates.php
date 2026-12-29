<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Mailer;

use App\User\Application\Service\DefaultEmailTemplates;
use App\User\Domain\ValueObject\EmailTemplate;
use App\User\Domain\ValueObject\EmailTemplateKind;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Letters live in config/emails/<kind>.md and <kind>.html, the first line of the
 * markdown file being "Subject: ...". The html is the markdown rendered once by hand.
 */
#[AsAlias(DefaultEmailTemplates::class)]
final readonly class FileDefaultEmailTemplates implements DefaultEmailTemplates
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/config/emails')]
        private string $dir,
    ) {
    }

    public function get(EmailTemplateKind $kind): EmailTemplate
    {
        $markdown = $this->read($kind->value . '.md');
        [$subjectLine, $body] = explode("\n", $markdown, 2) + ['', ''];

        return new EmailTemplate(
            trim((string)preg_replace('/^Subject:/', '', $subjectLine)),
            ltrim($body),
            $this->read($kind->value . '.html'),
        );
    }

    private function read(string $file): string
    {
        $content = file_get_contents($this->dir . '/' . $file);
        if ($content === false) {
            throw new \LogicException(sprintf('Default email template %s is missing', $file));
        }

        return $content;
    }
}
