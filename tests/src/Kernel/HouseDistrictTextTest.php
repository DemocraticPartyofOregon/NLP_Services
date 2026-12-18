<?php

namespace Drupal\Tests\nlpservices\Kernel;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Schema;
use Drupal\KernelTests\KernelTestBase;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpTurfs;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the house district as text: nlpservices_update_10014(), which turns
 * the HD number columns into text, and the HD lists, which must put North
 * Dakota's subdistricts (4A, 4B) and two-digit HDs in natural order on a
 * real database, where the column now sorts as text.
 */
#[Group('nlpservices')]
#[RunTestsInSeparateProcesses]
class HouseDistrictTextTest extends KernelTestBase {

  protected static $modules = ['user', 'file', 'nlpservices'];

  /**
   * The module has no config schema for nlpservices.configuration.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  private const array HD_COLUMNS = ['nlp_coordinator' => 'hd', 'nlp_legislative_fixes' => 'hd',
    'nlp_magic_word' => 'hd', 'nlp_nls' => 'hd', 'nlp_turf' => 'turfHd', 'nlp_voter_address' => 'hd'];

  private Connection $connection;
  private Schema $dbSchema;

  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('nlpservices', 'install');
    $this->installSchema('nlpservices', array_merge(array_keys(self::HD_COLUMNS), ['nlp_nls_status']));
    $this->connection = $this->container->get('database');
    $this->dbSchema = $this->connection->schema();
  }

  private function addNl(int $mcid, string $hd, string $precinct): void {
    $this->connection->insert('nlp_nls')
      ->fields(['mcid' => $mcid, 'committee' => 'District 4', 'hd' => $hd, 'precinct' => $precinct,
        'lastName' => 'NL' . $mcid])
      ->execute();
  }

  private function addTurf(int $mcid, string $hd): void {
    $this->connection->insert('nlp_turf')
      ->fields(['mcid' => $mcid, 'committee' => 'District 4', 'turfHd' => $hd, 'turfPrecinct' => 'P' . $mcid,
        'turfName' => 'Turf ' . $mcid])
      ->execute();
  }

  public function testUpdateTurnsTheHdNumbersIntoText(): void {
    // Put the columns back the way a 7.4 site had them, as numbers.
    foreach (self::HD_COLUMNS as $table => $field) {
      $this->dbSchema->changeField($table, $field, $field, ['type' => 'int', 'size' => 'tiny']);
    }
    $this->addNl(1, '7', '07-1');

    $message = nlpservices_update_10014();

    $this->assertStringContainsString('nlp_nls.hd', $message);
    $this->assertSame('7', $this->connection->query('SELECT hd FROM {nlp_nls} WHERE mcid = 1')->fetchField());
    $this->addNl(2, '4A', '04-1');
    $this->assertSame('4A', $this->connection->query('SELECT hd FROM {nlp_nls} WHERE mcid = 2')->fetchField());
  }

  public function testNlHdListIsInNaturalOrder(): void {
    $this->addNl(1, '10', 'P1');
    $this->addNl(2, '4B', 'P2');
    $this->addNl(3, '9', 'P3');
    $this->addNl(4, '4A', 'P4');

    /** @var NlpNls $nls */
    $nls = $this->container->get('nlpservices.nls');
    $this->assertSame(['4A', '4B', '9', '10'], $nls->getHdList('District 4'));
    $this->assertSame(['4A', '4B', '9', '10'], array_column($nls->getNls('District 4', 'All'), 'hd'));
    $this->assertSame([4], array_keys($nls->getNls('District 4', '4A')));
    $this->assertSame(['P4'], $nls->getPctList('District 4', '4A'));
  }

  public function testTurfHdListIsInNaturalOrder(): void {
    $this->addTurf(1, '10');
    $this->addTurf(2, '4B');
    $this->addTurf(3, '9');
    $this->addTurf(4, '4A');

    /** @var NlpTurfs $turfs */
    $turfs = $this->container->get('nlpservices.turfs');
    $this->assertSame(['4A', '4B', '9', '10'], $turfs->getTurfHD('District 4'));
    $this->assertSame(1, $turfs->getCommitteeTurfCount('District 4', '4A'));
    $this->assertSame(4, $turfs->getCommitteeTurfCount('District 4'));
  }

}
