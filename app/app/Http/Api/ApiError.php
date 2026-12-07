<?php

namespace App\Http\Api;

/**
 * Stable, machine-readable API error codes. The CLI maps them to exit codes,
 * so existing values must never change.
 */
enum ApiError: string
{
    case Unauthenticated = 'unauthenticated';
    case InvalidToken = 'invalid_token';
    case TokenExpired = 'token_expired';
    case TokenRevoked = 'token_revoked';
    case Forbidden = 'forbidden';
    case InvalidAddress = 'invalid_address';
    case EnvironmentMismatch = 'environment_mismatch';
    case EnvironmentNotFound = 'environment_not_found';
    case ObjectNotFound = 'object_not_found';
    case VersionNotFound = 'version_not_found';
    case ObjectNotYetValid = 'object_not_yet_valid';
    case ObjectExpired = 'object_expired';
    case InvalidVersion = 'invalid_version';

    public function status(): int
    {
        return match ($this) {
            self::Unauthenticated, self::InvalidToken, self::TokenExpired, self::TokenRevoked => 401,
            self::Forbidden => 403,
            self::EnvironmentNotFound, self::ObjectNotFound, self::VersionNotFound => 404,
            self::ObjectNotYetValid, self::ObjectExpired => 409,
            self::InvalidAddress, self::EnvironmentMismatch, self::InvalidVersion => 422,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Unauthenticated => 'No API token given. Send it as "Authorization: Bearer <token>".',
            self::InvalidToken => 'The API token is invalid.',
            self::TokenExpired => 'The API token has expired.',
            self::TokenRevoked => 'The API token has been revoked.',
            self::Forbidden => 'The API token does not grant access to this resource.',
            self::InvalidAddress => 'The address must look like organization.project[.environment].name.',
            self::EnvironmentMismatch => 'The address and the env parameter name different environments.',
            self::EnvironmentNotFound => 'The environment does not exist.',
            self::ObjectNotFound => 'The object does not exist.',
            self::VersionNotFound => 'The requested version does not exist.',
            self::ObjectNotYetValid => 'The object is not valid yet.',
            self::ObjectExpired => 'The object has expired.',
            self::InvalidVersion => 'The version must be a positive integer.',
        };
    }
}
