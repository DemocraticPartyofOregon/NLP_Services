<?php

namespace Drupal\Tests\nlpservices\Unit\Service;

use Drupal\nlpservices\GuzzleCompat;
use Drupal\Tests\nlpservices\Traits\GuzzleExceptionsTrait;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * GuzzleCompat must read a failed request the same way under the Guzzle 7
 * that Drupal 11.4 uses and the Guzzle 8 that Drupal 11.5 uses.
 */
#[Group('nlpservices')]
class GuzzleCompatTest extends UnitTestCase {
  use GuzzleExceptionsTrait;

  private function request(): Request {
    return new Request('GET', 'https://api.example.com/v4/people/1');
  }

  #[DataProvider('statusProvider')]
  public function testResponseIsReturnedWhenOneArrived(int $status): void {
    $response = new Response($status, [], '{"errors":[]}');
    $e = self::responseException('failed', $this->request(), $response);

    $this->assertSame($response, GuzzleCompat::response($e));
    $this->assertFalse(GuzzleCompat::isNoResponse($e));
  }

  public static function statusProvider(): array {
    return [[200], [404], [429], [503]];
  }

  public function testRequestExceptionWithoutAResponse(): void {
    $e = new RequestException('failed', $this->request());

    $this->assertNull(GuzzleCompat::response($e));
    $this->assertTrue(GuzzleCompat::isNoResponse($e));
  }

  public function testConnectException(): void {
    $e = new ConnectException('cURL error 7: Failed to connect', $this->request());

    $this->assertNull(GuzzleCompat::response($e));
    $this->assertTrue(GuzzleCompat::isNoResponse($e));
  }

  /**
   * Guzzle 8's NetworkException and NetworkTimeoutException implement
   * the PSR-18 interface without being ConnectExceptions.
   */
  public function testOtherNetworkException(): void {
    $e = new class('cURL error 28: Operation timed out', $this->request()) extends RuntimeException implements NetworkExceptionInterface {

      public function __construct(string $message, private readonly RequestInterface $request) {
        parent::__construct($message);
      }

      public function getRequest(): RequestInterface {
        return $this->request;
      }

    };

    $this->assertNull(GuzzleCompat::response($e));
    $this->assertTrue(GuzzleCompat::isNoResponse($e));
  }

  public function testGuzzle8NetworkTimeoutException(): void {
    $class = 'GuzzleHttp\Exception\NetworkTimeoutException';
    if (!class_exists($class)) {
      $this->markTestSkipped('Guzzle 8 only.');
    }
    $e = new $class('cURL error 28: Operation timed out', $this->request());

    $this->assertNull(GuzzleCompat::response($e));
    $this->assertTrue(GuzzleCompat::isNoResponse($e));
  }

  public function testTransferException(): void {
    $e = self::transferException('failed', $this->request());

    $this->assertNull(GuzzleCompat::response($e));
    $this->assertFalse(GuzzleCompat::isNoResponse($e));
  }

  public function testNonGuzzleException(): void {
    $e = new RuntimeException('boom', 503);

    $this->assertNull(GuzzleCompat::response($e));
    $this->assertFalse(GuzzleCompat::isNoResponse($e));
    $this->assertSame('', GuzzleCompat::curlError($e));
  }

  // ---------------------------------------------------------------------------
  // curlError
  // ---------------------------------------------------------------------------

  private const string CURL_TEXT = 'Operation timed out after 20001 milliseconds with 0 bytes received';

  /**
   * Guzzle 7 keeps cURL's text in the handler context.
   */
  public function testCurlErrorComesFromTheHandlerContext(): void {
    $e = new class('message with https://user:secret-key|0@api.example.com/v4/people/1', self::CURL_TEXT) extends RuntimeException {

      public function __construct(string $message, private readonly string $curlText) {
        parent::__construct($message);
      }

      public function getHandlerContext(): array {
        return ['errno' => 28, 'error' => $this->curlText];
      }

    };

    $this->assertSame(self::CURL_TEXT, GuzzleCompat::curlError($e));
  }

  /**
   * Guzzle 8 puts it only in the message. The URL after it, with its
   * credentials, must not be included.
   */
  public function testCurlErrorComesFromTheMessageWithoutTheUrl(): void {
    $message = 'cURL error 28: ' . self::CURL_TEXT
      . ' (see https://curl.se/libcurl/c/libcurl-errors.html) for https://user:secret-key|0@api.example.com/v4/people/1';
    $e = new ConnectException($message, $this->request());

    $error = GuzzleCompat::curlError($e);
    $this->assertSame(self::CURL_TEXT, $error);
    $this->assertStringNotContainsString('secret-key', $error);
  }

  public function testCurlErrorIsEmptyForAnHttpError(): void {
    $e = self::responseException('Client error: `GET https://api.example.com/v4/people/1` resulted in a `404 Not Found` response',
      $this->request(), new Response(404));

    $this->assertSame('', GuzzleCompat::curlError($e));
  }

}
