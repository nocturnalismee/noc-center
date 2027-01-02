<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServerToken;
use App\Services\Vulnerabilities\InventoryIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class InventoryController extends Controller
{
    private const JSON_MEDIA_TYPE = '/\Aapplication\/json(?:\s*;\s*(?:[^;,"\s]+\s*=\s*(?:"[^"]*"|[^;,"\s]*)\s*)?)*\z/i';

    public function __construct(private readonly InventoryIngestor $ingestor)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (($error = $this->transportError($request)) !== null) {
            return $this->error($error[0], $error[1]);
        }

        /** @var ServerToken $token */
        $token = $request->attributes->get('noc_token');

        try {
            $decoded = json_decode($this->body($request), true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($decoded)) {
                throw ValidationException::withMessages(['payload' => ['The payload must be a JSON object.']]);
            }

            $payload = $this->validated($decoded);
            $result = $this->ingestor->ingest($token->server, $payload);
        } catch (JsonException) {
            return $this->error('invalid_json', 400);
        } catch (ValidationException $exception) {
            return $this->error('unprocessable_entity', 422, $exception->errors());
        } catch (Throwable $exception) {
            report($exception);

            return $this->error('server_error', 500);
        }

        return $this->respond([
            'status' => $result['unchanged'] ? 'unchanged' : 'queued',
            'inventory_id' => (string) $result['inventory']->getKey(),
            'unchanged' => $result['unchanged'],
        ], 202);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validated(array $payload): array
    {
        $maxPackages = (int) config('vulnerabilities.inventory.max_packages', 10_000);

        $validator = Validator::make($payload, [
            'schema' => ['required', 'integer', 'in:1'],
            'collected_at' => ['required', 'date'],
            'system' => ['required', 'array'],
            'system.os_id' => ['required', 'string', 'max:64'],
            'system.os_id_like' => ['nullable', 'string', 'max:128'],
            'system.os_version' => ['required', 'string', 'max:64'],
            'system.os_codename' => ['nullable', 'string', 'max:64'],
            'system.os_pretty_name' => ['nullable', 'string', 'max:255'],
            'system.arch' => ['required', 'string', 'max:32'],
            'system.package_manager' => ['required', 'string', 'in:rpm,dpkg'],
            'packages' => ['required', 'array', 'min:1', 'max:'.$maxPackages],
            'packages.*' => ['required', 'array'],
            'packages.*.name' => ['required', 'string', 'max:255'],
            'packages.*.version' => ['required', 'string', 'max:255'],
            'packages.*.arch' => ['nullable', 'string', 'max:64'],
            'packages.*.source_name' => ['nullable', 'string', 'max:255'],
            'packages.*.source_version' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private function transportError(Request $request): ?array
    {
        $contentLength = $request->headers->get('Content-Length');

        if ($contentLength !== null && preg_match('/\A\d+\z/', trim($contentLength)) !== 1) {
            return ['bad_request', 400];
        }

        if (strlen($request->getContent()) > (int) config('vulnerabilities.inventory.max_bytes')) {
            return ['payload_too_large', 413];
        }

        if (! $this->isJson($request->headers->get('Content-Type'))) {
            return ['unsupported_media_type', 415];
        }

        return null;
    }

    private function isJson(?string $contentType): bool
    {
        return $contentType !== null && preg_match(self::JSON_MEDIA_TYPE, $contentType) === 1;
    }

    private function body(Request $request): string
    {
        return (string) $request->getContent();
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function error(string $error, int $status, array $errors = []): JsonResponse
    {
        $body = ['error' => $error];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->respond($body, $status);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function respond(array $body, int $status): JsonResponse
    {
        $payload = json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);

        if (! is_string($payload)) {
            $payload = '{"error":"server_error"}';
            $status = 500;
        }

        return (new JsonResponse)
            ->setJson($payload)
            ->setStatusCode($status)
            ->header('Cache-Control', 'no-store');
    }
}
