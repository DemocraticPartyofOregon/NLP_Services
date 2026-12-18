<?php

namespace Drupal\Tests\nlpservices\Kernel;

use Drupal\Core\Database\Connection;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests nlpservices_update_10013(), which renames the party organization
 * 'hd' to 'ld' (legislative district) and clears the HD of county
 * coordinators.
 */
#[Group('nlpservices')]
#[RunTestsInSeparateProcesses]
class LegislativeDistrictUpdateTest extends KernelTestBase {

  protected static $modules = ['user', 'file', 'nlpservices'];

  /**
   * The module has no config schema for nlpservices.configuration.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  private Connection $connection;

  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('nlpservices', 'install');
    $this->installSchema('nlpservices', ['nlp_coordinator']);
    $this->connection = $this->container->get('database');
  }

  private function addCoordinator(int $mcid, string $scope, ?int $hd, ?string $county = NULL): void {
    $this->connection->insert('nlp_coordinator')->fields([
      'committee' => 'District 12', 'mcid' => $mcid, 'scope' => $scope, 'hd' => $hd, 'county' => $county,
      'firstName' => 'A', 'lastName' => 'B', 'email' => 'a@b.c',
    ])->execute();
  }

  public function testRenamesTheHdOrganization(): void {
    $this->config('nlpservices.configuration')->set('nlpservices-party-organization', 'hd')->save();

    nlpservices_update_10013();

    $this->assertSame('ld', $this->config('nlpservices.configuration')->get('nlpservices-party-organization'));
  }

  public function testLeavesTheCountyOrganizationAlone(): void {
    $this->config('nlpservices.configuration')->set('nlpservices-party-organization', 'county')->save();

    nlpservices_update_10013();

    $this->assertSame('county', $this->config('nlpservices.configuration')->get('nlpservices-party-organization'));
  }

  public function testClearsTheHdOfCountyCoordinatorsOnly(): void {
    $this->addCoordinator(1, 'county', 12, 'Burleigh');
    $this->addCoordinator(2, 'hd', 12);
    $this->addCoordinator(3, 'precinct', 12);

    nlpservices_update_10013();

    $hds = $this->connection->query('SELECT mcid, hd FROM {nlp_coordinator} ORDER BY mcid')->fetchAllKeyed();
    $this->assertSame(['1' => NULL, '2' => '12', '3' => '12'], $hds);
  }

  public function testRunningItAgainChangesNothing(): void {
    $this->addCoordinator(1, 'county', 12, 'Burleigh');
    nlpservices_update_10013();
    $this->assertSame('Nothing to change.', nlpservices_update_10013());
  }

}
