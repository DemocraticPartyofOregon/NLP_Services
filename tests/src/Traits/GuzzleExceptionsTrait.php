<?php

namespace Drupal\Tests\nlpservices\Traits;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Builds Guzzle exceptions the way the installed Guzzle version expects.
 *
 * The module runs on Drupal 11.4 (Guzzle 7) and Drupal 11.5 (Guzzle 8), and
 * the tests have to pass on both. Guzzle 8 changed these constructors:
 *
 * - RequestException no longer takes a response: its third argument is now
 *   the exception code. A failure that came with a response is a
 *   ResponseException (or its ClientException/ServerException subclasses).
 * - TransferException requires the failed request.
 */
trait GuzzleExceptionsTrait {

  /**
   * Whether the installed Guzzle is version 8 or later.
   */
  protected static function isGuzzle8(): bool {
    return class_exists('GuzzleHttp\Exception\ResponseException');
  }

  /**
   * The exception Guzzle throws when a request is answered with $response:
   * a ClientException for a 4xx, a ServerException for a 5xx, otherwise a
   * RequestException (Guzzle 7) or ResponseException (Guzzle 8).
   * getCode() returns the response's status code in each case.
   */
  protected static function responseException(string $message, RequestInterface $request, ResponseInterface $response): RequestException {
    $status = $response->getStatusCode();
    if ($status >= 400 && $status < 500) {
      return new ClientException($message, $request, $response);
    }
    if ($status >= 500) {
      return new ServerException($message, $request, $response);
    }
    if (self::isGuzzle8()) {
      $class = 'GuzzleHttp\Exception\ResponseException';
      return new $class($message, $request, $response);
    }
    return new RequestException($message, $request, $response);
  }

  /**
   * A generic transfer failure, for code that only catches GuzzleException.
   */
  protected static function transferException(string $message, ?RequestInterface $request = NULL): TransferException {
    if (self::isGuzzle8()) {
      return new TransferException($message, $request ?? new Request('GET', 'https://example.com/'));
    }
    return new TransferException($message);
  }

}
