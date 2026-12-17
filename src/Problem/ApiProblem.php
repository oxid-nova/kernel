<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Problem;

use OxidNova\PlatformContracts\Api\SchemaError;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A refusal that the caller can act on. The listener writes it as RFC 9457 problem details. The texts are
 * fixed: they never hold request data.
 */
final class ApiProblem extends HttpException
{
    /** @var list<array{code: string, message: string, field: string}> */
    private array $errors = [];

    /**
     * No valid credentials. The caller must get a token, or use the certificate of its client.
     */
    public static function unauthorized(): self
    {
        $detail = 'The client certificate or the access token is not valid.';

        return new self(401, $detail, null, ['WWW-Authenticate' => 'Bearer']);
    }

    public static function forbidden(): self
    {
        return new self(403, 'The access token does not hold the scope of this operation.');
    }

    public static function notFound(): self
    {
        return new self(404, 'The resource does not exist.');
    }

    public static function badRequest(string $detail): self
    {
        return new self(400, $detail);
    }

    /**
     * The request does not fit the current state of the resource.
     */
    public static function conflict(string $detail): self
    {
        return new self(409, $detail);
    }

    public static function notImplemented(): self
    {
        return new self(501, 'This version of the platform does not implement the operation.');
    }

    public static function unprocessable(string $detail): self
    {
        return new self(422, $detail);
    }

    /**
     * @param list<SchemaError> $errors the places where the request does not agree with the schema of the
     *                                  contract, or with a rule of the platform that the schema cannot express
     */
    public static function invalid(array $errors): self
    {
        $problem = new self(422, 'The request does not agree with the contract.');
        foreach ($errors as $error) {
            $problem->errors[] = ['code' => 'invalid', 'message' => $error->message, 'field' => $error->pointer];
        }

        return $problem;
    }

    public static function duplicate(string $field): self
    {
        $problem = new self(422, 'A resource with this value exists.');
        $problem->errors[] = ['code' => 'duplicate', 'message' => 'The value is in use.', 'field' => $field];

        return $problem;
    }

    /**
     * @return array<string, mixed> the members that this problem adds to type, title and status
     */
    public function members(): array
    {
        return ['detail' => $this->getMessage()] + ($this->errors === [] ? [] : ['errors' => $this->errors]);
    }
}
