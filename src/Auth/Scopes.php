<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Auth;

/**
 * Scope lists as the database and the OAuth request hold them.
 */
final class Scopes
{
    /**
     * @return list<string>
     */
    public static function fromJson(string $json): array
    {
        $scopes = json_decode($json, true, 4, JSON_THROW_ON_ERROR);

        return is_array($scopes) ? array_values(array_filter($scopes, is_string(...))) : [];
    }

    /**
     * @param mixed $requested the "scope" parameter of a token request: scopes with a space between them
     * @param list<string> $permitted
     *
     * @return list<string> the permitted scopes that the request names; all permitted scopes without the parameter
     */
    public static function granted(mixed $requested, array $permitted): array
    {
        if (!is_string($requested) || trim($requested) === '') {
            return $permitted;
        }

        return array_values(array_intersect($permitted, explode(' ', $requested)));
    }
}
