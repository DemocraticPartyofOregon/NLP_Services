<?php

namespace Drupal\nlpservices;

use GuzzleHttp\Exception\RequestException;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Reads a failed Guzzle request the same way under Guzzle 7 and Guzzle 8.
 *
 * Drupal 11.4 uses Guzzle 7, and Drupal 11.5 uses Guzzle 8, which changed
 * where a failed request's response is kept:
 *
 * - In Guzzle 7, every RequestException has getResponse() and hasResponse(),
 *   and getResponse() returns NULL when no response arrived.
 * - In Guzzle 8, only RequestException's ResponseException subclass (which
 *   includes ClientException and ServerException) has getResponse(), and it
 *   always has a response. Calling getResponse() or hasResponse() on any
 *   other RequestException is a fatal error.
 *
 * Guzzle 8 also reports a request that got no answer at all (for example,
 * cURL error 28, a timeout with 0 bytes received) as a NetworkException
 * that is not a ConnectException. Guzzle 7 reported it as a ConnectException
 * or as a RequestException without a response.
 */
final class GuzzleCompat {

  /**
   * The response that came with a failed request, if there was one.
   *
   * @param Throwable $e - what the request threw or was rejected with.
   * @return ResponseInterface|null - NULL when no response arrived, or $e
   *   isn't a Guzzle request failure.
   */
  public static function response(Throwable $e): ?ResponseInterface {
    if (!($e instanceof RequestException) || !method_exists($e, 'getResponse')) {
      return NULL;
    }
    return $e->getResponse();
  }

  /**
   * Whether a request failed before any response arrived: the connection
   * couldn't be made or was dropped, or the server never answered in time.
   */
  public static function isNoResponse(Throwable $e): bool {
    // Guzzle 7's ConnectException and Guzzle 8's NetworkException (which
    // includes its ConnectException) both implement this PSR-18 interface.
    if ($e instanceof NetworkExceptionInterface) {
      return TRUE;
    }
    return $e instanceof RequestException && self::response($e) === NULL;
  }

  /**
   * cURL's own description of a failed transfer, such as "Operation timed
   * out after 20001 milliseconds with 0 bytes received", for the log.
   *
   * Never returns the exception message itself: under Guzzle 7 it ends with
   * the request URL, which carries the VAN credentials. Guzzle 7 keeps cURL's
   * text in the handler context. Guzzle 8 dropped the handler context and
   * puts the text only in the message (with the credentials redacted), as
   * "cURL error 28: <text> (see https://curl.se/...) for <URL>", so only the
   * <text> part is taken from it.
   *
   * @return string - '' when $e isn't a cURL failure.
   */
  public static function curlError(Throwable $e): string {
    if (method_exists($e, 'getHandlerContext')) {
      $context = $e->getHandlerContext();
      if (!empty($context['error'])) {
        return (string) $context['error'];
      }
    }
    if (preg_match('/^cURL error \d+: (.+?) \(see https?:\/\/curl\./s', $e->getMessage(), $matches)) {
      return $matches[1];
    }
    return '';
  }

}
