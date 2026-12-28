<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Request;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function array_filter;
use function explode;
use function is_string;
use function json_decode;
use function json_last_error;

use const JSON_ERROR_NONE;

final class Parser implements ParserInterface
{
    use UploadParserTrait;

    /**
     * @param bool $withReferences also returns the parameters that may refer to a persisted document,
     *                             in which case "query" is neither required nor checked
     */
    public function parse(Request $request, bool $withReferences = false): array
    {
        // Extracts the GraphQL request parameters
        $parsedBody = $this->getParsedBody($request);

        return $this->getParams($request, $parsedBody, $withReferences);
    }

    /**
     * Gets the body from the request based on Content-Type header.
     */
    private function getParsedBody(Request $request): array
    {
        $body = $request->getContent();
        $method = $request->getMethod();
        $contentType = explode(';', (string) $request->headers->get('content-type'), 2)[0];

        switch ($contentType) {
            // Plain string
            case static::CONTENT_TYPE_GRAPHQL:
                $parsedBody = [static::PARAM_QUERY => $body];
                break;

                // JSON object
            case static::CONTENT_TYPE_JSON:
                if (empty($body)) {
                    if (Request::METHOD_GET === $method) {
                        $parsedBody = [];
                        break;
                    }
                    throw new BadRequestHttpException('The request content body must not be empty when using json content type request.');
                }

                $parsedBody = json_decode($body, true);

                if (JSON_ERROR_NONE !== json_last_error()) {
                    throw new BadRequestHttpException('POST body sent invalid JSON');
                }
                break;

                // URL-encoded query-string
            case static::CONTENT_TYPE_FORM:
                $parsedBody = $request->request->all();
                break;

            case static::CONTENT_TYPE_FORM_DATA:
                $parsedBody = $this->handleUploadedFiles($request->request->all(), $request->files->all());
                break;

            default:
                $parsedBody = [];
                break;
        }

        return $parsedBody;
    }

    /**
     * Gets the GraphQL parameters from the request.
     */
    private function getParams(Request $request, array $data = [], bool $withReferences = false): array
    {
        // "0" is a valid ID
        $documentId = $data[static::PARAM_DOCUMENT_ID] ?? null;

        // Add default request parameters
        $data = array_filter($data) + [
            static::PARAM_QUERY => null,
            static::PARAM_VARIABLES => null,
            static::PARAM_OPERATION_NAME => null,
        ];

        // Use all query parameters, since starting from Symfony 6 there will be an exception accessing array parameters
        // via request->query->get(key), and another exception accessing non-array parameter via request->query->all(key)
        $queryParameters = $request->query->all();

        // Override request using query-string parameters
        $query = $queryParameters[static::PARAM_QUERY] ?? $data[static::PARAM_QUERY];
        $variables = $queryParameters[static::PARAM_VARIABLES] ?? $data[static::PARAM_VARIABLES];
        $operationName = $queryParameters[static::PARAM_OPERATION_NAME] ?? $data[static::PARAM_OPERATION_NAME];

        // `query` parameter is mandatory.
        if (empty($query) && !$withReferences) {
            throw new BadRequestHttpException('Must provide query parameter');
        }

        // Variables can be defined using a JSON-encoded object.
        // If the parsing fails, an exception will be thrown.
        if (is_string($variables)) {
            $variables = json_decode($variables, true);

            if (JSON_ERROR_NONE !== json_last_error()) {
                throw new BadRequestHttpException('Variables are invalid JSON');
            }
        }

        $params = [
            static::PARAM_QUERY => $query,
            static::PARAM_VARIABLES => $variables,
            static::PARAM_OPERATION_NAME => $operationName,
        ];

        if ($withReferences) {
            $params[static::PARAM_EXTENSIONS] = $queryParameters[static::PARAM_EXTENSIONS] ?? $data[static::PARAM_EXTENSIONS] ?? null;
            $params[static::PARAM_DOCUMENT_ID] = $queryParameters[static::PARAM_DOCUMENT_ID] ?? $documentId;
        }

        return $params;
    }
}
