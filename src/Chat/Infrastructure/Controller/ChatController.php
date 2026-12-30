<?php

declare(strict_types=1);

namespace App\Chat\Infrastructure\Controller;

use Aljerom\SymfonyBoilerplate\CQRS\CommandBus;
use Aljerom\SymfonyBoilerplate\CQRS\QueryBus;
use App\Chat\Application\Message\Command\DeleteChatMessageCommand;
use App\Chat\Application\Message\Command\EditChatMessageCommand;
use App\Chat\Application\Message\Command\MarkChatReadCommand;
use App\Chat\Application\Message\Command\PostChatMessageCommand;
use App\Chat\Application\Message\Command\UpdateChatBoardSettingsCommand;
use App\Chat\Application\Message\Command\UpdateChatSettingsCommand;
use App\Chat\Application\Message\Query\GetChatBoardSettingsQuery;
use App\Chat\Application\Message\Query\GetChatFileQuery;
use App\Chat\Application\Message\Query\GetChatMessagesQuery;
use App\Chat\Application\Message\Query\GetChatSettingsQuery;
use App\Chat\Application\Message\Query\GetChatUnreadQuery;
use App\Chat\Domain\ValueObject\ChatFile;
use App\Shared\Infrastructure\Http\RangeStreamedResponse;
use App\Shared\Infrastructure\Security\SecurityUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class ChatController extends AbstractController
{
    public function __construct(
        private CommandBus $commandBus,
        private QueryBus $queryBus,
    ) {
    }

    public function messages(GetChatMessagesQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function post(PostChatMessageCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->commandBus->dispatch($command), Response::HTTP_CREATED);
    }

    public function edit(EditChatMessageCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->commandBus->dispatch($command));
    }

    public function delete(DeleteChatMessageCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function markRead(MarkChatReadCommand $command, Security $security): Response
    {
        $command->actorId = $this->actorId($security);
        $this->commandBus->dispatch($command);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    public function unread(GetChatUnreadQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function download(GetChatFileQuery $query, Security $security): Response
    {
        $query->actorId = $this->actorId($security);

        /** @var array{file: ChatFile, stream: resource} $result */
        $result = $this->queryBus->query($query);
        $file = $result['file'];
        $stream = $result['stream'];
        $contentType = str_starts_with($file->mimeType, 'text/') ? 'text/plain; charset=utf-8' : $file->mimeType;

        return new RangeStreamedResponse($stream, $file->sizeBytes, [
            'Content-Type' => $contentType,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $file->isImage() ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $file->name,
                $this->fileNameFallback($file->name),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; sandbox",
            // messages never change their file, only disappear
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function boardSettings(GetChatBoardSettingsQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function updateBoardSettings(UpdateChatBoardSettingsCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->commandBus->dispatch($command));
    }

    public function settings(GetChatSettingsQuery $query, Security $security): JsonResponse
    {
        $query->actorId = $this->actorId($security);

        return $this->json($this->queryBus->query($query));
    }

    public function updateSettings(UpdateChatSettingsCommand $command, Security $security): JsonResponse
    {
        $command->actorId = $this->actorId($security);

        return $this->json($this->commandBus->dispatch($command));
    }

    private function actorId(Security $security): string
    {
        $user = $security->getUser();
        if (!$user instanceof SecurityUser) {
            throw new \LogicException('Unexpected user type');
        }

        return (string)$user->getId();
    }

    private function fileNameFallback(string $fileName): string
    {
        $fallback = preg_replace('/[^\x20-\x7E]/', '_', $fileName) ?? 'file';
        $fallback = str_replace(['%', '/', '\\'], '_', $fallback);

        return $fallback === '' ? 'file' : $fallback;
    }
}
