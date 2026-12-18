<?php

namespace Drupal\Tests\nlpservices\Kernel;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\Core\Database\Schema;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests nlpservices_update_10011(), which renames the county column to
 * committee in the tables where it holds the VoteBuilder committee.
 *
 * It changes every site's data, and whether MySQL carries a renamed column's
 * primary key and indexes along can only be seen on a real database.  The
 * tables are installed from the current schema and then put back the way a
 * V7_3 site has them, with the column named county.
 */
#[Group('nlpservices')]
#[RunTestsInSeparateProcesses]
class CommitteeColumnUpdateTest extends KernelTestBase {

  protected static $modules = ['user', 'file', 'nlpservices'];

  /**
   * The module has no config schema for nlpservices.configuration.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  private const array COMMITTEE_TABLES = ['nlp_awards', 'nlp_coordinator', 'nlp_instructions',
    'nlp_legislative_fixes', 'nlp_magic_word', 'nlp_nls', 'nlp_nls_status', 'nlp_results',
    'nlp_turf', 'nlp_turf_assignment', 'nlp_voter_turf'];

  private Connection $connection;
  private Schema $dbSchema;

  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('nlpservices', 'install');
    $this->installSchema('nlpservices', array_merge(self::COMMITTEE_TABLES,
      ['nlp_voter_address', 'nlp_ballot_count']));
    $this->connection = $this->container->get('database');
    $this->dbSchema = $this->connection->schema();

    // The geographic county columns come later, in update 10012.
    $this->dbSchema->dropField('nlp_nls', 'county');
    $this->dbSchema->dropField('nlp_coordinator', 'county');
    $this->dbSchema->dropField('nlp_turf', 'turfCounty');
    $schema = nlpservices_schema();
    foreach (self::COMMITTEE_TABLES as $table) {
      $this->dbSchema->changeField($table, 'committee', 'county', $schema[$table]['fields']['committee']);
      if ($this->dbSchema->indexExists($table, 'committee')) {
        $this->dbSchema->dropIndex($table, 'committee');
        $this->dbSchema->addIndex($table, 'county', ['county'],
          ['fields' => ['county' => $schema[$table]['fields']['committee']]]);
      }
    }
  }

  public function testRenamesTheColumnAndKeepsTheData(): void {
    $this->connection->insert('nlp_turf')->fields(['county' => 'Denver', 'turfName' => 'T1'])->execute();
    $this->connection->insert('nlp_nls_status')->fields(['county' => 'Denver', 'mcid' => 5])->execute();

    nlpservices_update_10011();

    foreach (self::COMMITTEE_TABLES as $table) {
      $this->assertTrue($this->dbSchema->fieldExists($table, 'committee'), "$table.committee");
      $this->assertFalse($this->dbSchema->fieldExists($table, 'county'), "$table.county");
    }
    $this->assertSame('Denver', $this->connection->query('SELECT committee FROM {nlp_turf}')->fetchField());
    $this->assertSame('Denver', $this->connection->query('SELECT committee FROM {nlp_nls_status}')->fetchField());
  }

  public function testTheRenamedColumnStaysInThePrimaryKey(): void {
    nlpservices_update_10011();

    $this->connection->insert('nlp_nls_status')->fields(['committee' => 'Denver', 'mcid' => 5])->execute();
    // The same MCID may be an NL in another committee.
    $this->connection->insert('nlp_nls_status')->fields(['committee' => 'Boulder', 'mcid' => 5])->execute();
    $this->expectException(IntegrityConstraintViolationException::class);
    $this->connection->insert('nlp_nls_status')->fields(['committee' => 'Denver', 'mcid' => 5])->execute();
  }

  public function testRebuildsTheIndexUnderTheNewName(): void {
    nlpservices_update_10011();

    foreach (['nlp_nls', 'nlp_results', 'nlp_turf', 'nlp_voter_turf'] as $table) {
      $this->assertTrue($this->dbSchema->indexExists($table, 'committee'), "$table index committee");
      $this->assertFalse($this->dbSchema->indexExists($table, 'county'), "$table index county");
    }
  }

  public function testLeavesTheGeographicCountyColumnsAlone(): void {
    nlpservices_update_10011();

    $this->assertTrue($this->dbSchema->fieldExists('nlp_voter_address', 'county'));
    $this->assertTrue($this->dbSchema->fieldExists('nlp_ballot_count', 'county'));
    $this->assertTrue($this->dbSchema->indexExists('nlp_ballot_count', 'county'));
  }

  public function testRenamesTheCommitteeWideCoordinatorScope(): void {
    $coordinator = ['county' => 'Denver', 'firstName' => 'A', 'lastName' => 'B', 'email' => 'a@b.c'];
    $this->connection->insert('nlp_coordinator')->fields($coordinator + ['mcid' => 1, 'scope' => 'county'])->execute();
    $this->connection->insert('nlp_coordinator')->fields($coordinator + ['mcid' => 2, 'scope' => 'hd'])->execute();

    nlpservices_update_10011();

    $scopes = $this->connection->query('SELECT mcid, scope FROM {nlp_coordinator} ORDER BY mcid')->fetchAllKeyed();
    $this->assertSame(['1' => 'committee', '2' => 'hd'], $scopes);
  }

  public function testMovesTheCommitteeNamesConfig(): void {
    $config = $this->config('nlpservices.configuration');
    $config->set('nlpservices-county-names', ['Boulder', 'Denver'])->save();

    nlpservices_update_10011();

    $config = $this->config('nlpservices.configuration');
    $this->assertSame(['Boulder', 'Denver'], $config->get('nlpservices-committee-names'));
    $this->assertNull($config->get('nlpservices-county-names'));
  }

  public function testRunningItAgainChangesNothing(): void {
    $this->connection->insert('nlp_turf')->fields(['county' => 'Denver', 'turfName' => 'T1'])->execute();
    nlpservices_update_10011();

    $this->assertSame('The county columns were already renamed.', nlpservices_update_10011());
    $this->assertSame('Denver', $this->connection->query('SELECT committee FROM {nlp_turf}')->fetchField());
    $this->assertTrue($this->dbSchema->indexExists('nlp_turf', 'committee'));
  }

}
