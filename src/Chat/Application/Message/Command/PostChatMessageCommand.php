<?php

declare(strict_types=1);

namespace App\Chat\Application\Message\Command;

use Aljerom\SymfonyBoilerplate\CQRS\Command;
use App\Chat\Domain\Entity\ChatMessage;
use App\Shared\Application\Media\AttachmentFile;
use App\Shared\Application\Media\MediaPolicy;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class PostChatMessageCommand implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $projectId,
        #[Assert\Length(max: ChatMessage::MAX_BODY_LENGTH)]
        public string $body = '',
        #[Assert\Uuid]
        public ?string $replyToId = null,
        // the per-type limits (10 MB for images…) do not apply: Chat settings set the file limit
        #[AttachmentFile(maxFiles: 1, maxTotalBytes: MediaPolicy::MAX_MEDIA_BYTES, maxBytes: MediaPolicy::MAX_MEDIA_BYTES)]
        public ?UploadedFile $file = null,
        public string $actorId = '',
    ) {
    }
}
