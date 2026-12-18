<?php

namespace Drupal\Tests\nlpservices\Kernel;

use Drupal\Core\Database\Connection;
use Drupal\KernelTests\KernelTestBase;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpTurfs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the queries behind the county filter of a site organized by
 * legislative district (North Dakota), where a committee contains parts of
 * several counties: the county lists, and the NL, precinct and turf lists
 * narrowed to a county.
 */
#[CoversClass(NlpNls::class)]
#[CoversClass(NlpTurfs::class)]
#[Group('nlpservices')]
#[RunTestsInSeparateProcesses]
class CountyFilterQueriesTest extends KernelTestBase {

  protected static $modules = ['user', 'file', 'nlpservices'];

  private NlpNls $nls;
  private NlpTurfs $turfs;
  private Connection $connection;

  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('nlpservices', ['nlp_nls', 'nlp_nls_status', 'nlp_turf']);
    $this->nls = $this->container->get('nlpservices.nls');
    $this->turfs = $this->container->get('nlpservices.turfs');
    $this->connection = $this->container->get('database');

    // Committee Region 3 holds HDs 7 and 8.  HD 7 contains parts of Cass and
    // Burleigh counties; HD 8 is all in Cass.  Region 4 is another committee.
    $this->addNl(101, 'Region 3', 7, '07-1', 'Cass');
    $this->addNl(102, 'Region 3', 7, '07-2', 'Cass');
    $this->addNl(103, 'Region 3', 7, '07-5', 'Burleigh');
    $this->addNl(104, 'Region 3', 8, '08-1', 'Cass');
    $this->addNl(105, 'Region 3', 7, '07-9', NULL);
    $this->addNl(106, 'Region 4', 7, '07-3', 'Barnes');

    $this->addTurf(101, 'Region 3', 7, '07-1', 'Cass');
    $this->addTurf(102, 'Region 3', 7, '07-2', 'Cass');
    $this->addTurf(103, 'Region 3', 7, '07-5', 'Burleigh');
    $this->addTurf(104, 'Region 3', 8, '08-1', 'Cass');
    $this->addTurf(105, 'Region 3', 7, '07-9', '');
    $this->addTurf(106, 'Region 4', 7, '07-3', 'Barnes');
  }

  private function addNl(int $mcid, string $committee, int $hd, string $precinct, ?string $county): void {
    $this->connection->insert('nlp_nls')
      ->fields(['mcid' => $mcid, 'committee' => $committee, 'hd' => $hd, 'precinct' => $precinct,
        'county' => $county, 'lastName' => 'NL' . $mcid])
      ->execute();
  }

  private function addTurf(int $mcid, string $committee, int $hd, string $precinct, ?string $county): void {
    $this->connection->insert('nlp_turf')
      ->fields(['mcid' => $mcid, 'committee' => $committee, 'turfHd' => $hd, 'turfPrecinct' => $precinct,
        'turfCounty' => $county, 'turfName' => 'Turf ' . $mcid])
      ->execute();
  }

  public function testGetCountyListOfACommittee(): void {
    $this->assertSame(['Burleigh', 'Cass'], $this->nls->getCountyList('Region 3'));
  }

  public function testGetCountyListOfAnHd(): void {
    $this->assertSame(['Burleigh', 'Cass'], $this->nls->getCountyList('Region 3', 7));
    $this->assertSame(['Cass'], $this->nls->getCountyList('Region 3', 8));
  }

  public function testGetNlsInACountyWithinAnHd(): void {
    $this->assertSame([101, 102], array_keys($this->nls->getNls('Region 3', 7, '', 'Cass')));
    $this->assertSame([103], array_keys($this->nls->getNls('Region 3', 7, '', 'Burleigh')));
    $this->assertCount(4, $this->nls->getNls('Region 3', 7));
  }

  public function testGetPctListInACounty(): void {
    $this->assertSame(['07-1', '07-2'], $this->nls->getPctList('Region 3', 7, 'Cass'));
    $this->assertSame(['07-1', '07-2', '07-5', '07-9'], $this->nls->getPctList('Region 3', 7));
  }

  public function testGetCommitteeNlsInACounty(): void {
    $this->connection->insert('nlp_nls_status')
      ->fields(['mcid' => 101, 'committee' => 'Region 3'])->execute();
    $this->connection->insert('nlp_nls_status')
      ->fields(['mcid' => 103, 'committee' => 'Region 3'])->execute();
    $this->assertSame([101], array_keys($this->nls->getCommitteeNls('Region 3', 7, 'Cass')));
  }

  public function testGetCountiesByMcid(): void {
    $counties = $this->nls->getCountiesByMcid('Region 3');
    $this->assertSame('Cass', $counties[101]);
    $this->assertSame('Burleigh', $counties[103]);
    $this->assertNull($counties[105]);
    $this->assertArrayNotHasKey(106, $counties);
  }

  public function testGetTurfCountyNames(): void {
    $this->assertSame(['Burleigh', 'Cass'], $this->turfs->getTurfCountyNames('Region 3', 7));
    $this->assertSame(['Cass'], $this->turfs->getTurfCountyNames('Region 3', 8));
    $this->assertSame(['Burleigh', 'Cass'], $this->turfs->getTurfCountyNames('Region 3'));
  }

  public function testGetTurfPrecinctNamesInACounty(): void {
    $this->assertSame(['07-5' => '07-5'], $this->turfs->getTurfPrecinctNames('Region 3', 7, 'Burleigh'));
    $this->assertCount(4, $this->turfs->getTurfPrecinctNames('Region 3', 7));
  }

}
