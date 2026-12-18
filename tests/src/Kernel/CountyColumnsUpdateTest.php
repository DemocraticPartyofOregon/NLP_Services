<?php

namespace Drupal\Tests\nlpservices\Kernel;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Schema;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests nlpservices_update_10012(), which adds the geographic county to
 * turfs, NLs and coordinators and sets each existing turf's county from its
 * voters.  The county is found with a correlated subquery in an UPDATE,
 * which only a real MySQL/MariaDB database can run.
 */
#[Group('nlpservices')]
#[RunTestsInSeparateProcesses]
class CountyColumnsUpdateTest extends KernelTestBase {

  protected static $modules = ['user', 'file', 'nlpservices'];

  private const array NEW_FIELDS = ['nlp_turf' => 'turfCounty', 'nlp_nls' => 'county',
    'nlp_coordinator' => 'county'];

  private Connection $connection;
  private Schema $dbSchema;

  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('nlpservices', 'install');
    $this->installSchema('nlpservices', ['nlp_turf', 'nlp_nls', 'nlp_coordinator', 'nlp_voter_address']);
    $this->connection = $this->container->get('database');
    $this->dbSchema = $this->connection->schema();
    // As a site has them before the update.
    foreach (self::NEW_FIELDS as $table => $field) {
      $this->dbSchema->dropField($table, $field);
    }
  }

  private function addTurf(): int {
    return (int) $this->connection->insert('nlp_turf')
      ->fields(['committee' => 'Region 3', 'turfHd' => 21, 'turfPrecinct' => '2101'])
      ->execute();
  }

  private function addVoters(int $turfIndex, array $countiesByVanid): void {
    foreach ($countiesByVanid as $vanid => $county) {
      $this->connection->insert('nlp_voter_address')
        ->fields(['vanid' => $vanid, 'turfIndex' => $turfIndex, 'county' => $county])
        ->execute();
    }
  }

  private function turfCounty(int $turfIndex): ?string {
    $county = $this->connection->query('SELECT turfCounty FROM {nlp_turf} WHERE turfIndex = :t',
      [':t' => $turfIndex])->fetchField();
    return $county === FALSE ? NULL : $county;
  }

  public function testAddsTheCountyColumns(): void {
    nlpservices_update_10012();

    foreach (self::NEW_FIELDS as $table => $field) {
      $this->assertTrue($this->dbSchema->fieldExists($table, $field), "$table.$field");
    }
  }

  public function testATurfGetsItsVotersCounty(): void {
    $turf = $this->addTurf();
    $this->addVoters($turf, [1 => 'Cass', 2 => 'Cass']);

    $this->assertStringContainsString('Set the county of 1 turfs from their voters.',
      nlpservices_update_10012());

    $this->assertSame('Cass', $this->turfCounty($turf));
  }

  public function testAStrayVoterRecordDoesNotDecideTheCounty(): void {
    $turf = $this->addTurf();
    $this->addVoters($turf, [1 => 'Traill', 2 => 'Cass', 3 => 'Cass']);

    nlpservices_update_10012();

    $this->assertSame('Cass', $this->turfCounty($turf));
  }

  public function testATurfWithoutVotersOrCountiesStaysEmpty(): void {
    $noVoters = $this->addTurf();
    $noCounty = $this->addTurf();
    $this->addVoters($noCounty, [1 => '', 2 => NULL]);

    nlpservices_update_10012();

    $this->assertNull($this->turfCounty($noVoters));
    $this->assertNull($this->turfCounty($noCounty));
  }

  public function testRunningItAgainKeepsTheCounty(): void {
    $turf = $this->addTurf();
    $this->addVoters($turf, [1 => 'Cass']);
    nlpservices_update_10012();

    $this->assertSame('The county columns were already added.', nlpservices_update_10012());
    $this->assertSame('Cass', $this->turfCounty($turf));
  }

}
