<?php

namespace ErnestDefoe\Marginalia\Api\Controller;

use ErnestDefoe\Marginalia\Export;
use Flarum\Http\RequestUtil;
use Flarum\Locale\TranslatorInterface;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * GET /api/marginalia/export?format=markdown|json — the reader's own
 * highlights, notes and bookmarks as a download. Nobody can export anybody
 * else's: there is no user parameter.
 */
class ExportController implements RequestHandlerInterface
{
    public function __construct(private Export $export, private TranslatorInterface $translator)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $rows = $this->export->rows($actor);
        $format = ($request->getQueryParams()['format'] ?? 'markdown') === 'json' ? 'json' : 'markdown';

        if ($format === 'json') {
            return (new JsonResponse($rows, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                ->withHeader('Content-Disposition', 'attachment; filename="highlights.json"');
        }

        $body = $this->export->markdown(
            $rows,
            $this->translator->trans('ernestdefoe-marginalia.api.export.title'),
            $this->translator->trans('ernestdefoe-marginalia.api.export.bookmarks'),
            $this->translator->trans('ernestdefoe-marginalia.api.export.unavailable'),
            $this->translator->trans('ernestdefoe-marginalia.api.export.truncated', ['count' => Export::CAP])
        );

        $response = new Response('php://temp', 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="highlights.md"',
        ]);
        $response->getBody()->write($body);

        return $response;
    }
}
