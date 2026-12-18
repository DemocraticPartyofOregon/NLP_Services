<?php

namespace Drupal\Tests\nlpservices\Unit\Service {

  use Drupal\Core\Database\Connection;
  use Drupal\Core\Database\Query\Delete;
  use Drupal\Core\Database\Query\Insert;
  use Drupal\Core\Database\Query\Select;
  use Drupal\Core\Database\StatementInterface;
  use Drupal\nlpservices\NlpCoordinators;
  use Drupal\Tests\UnitTestCase;

  class NlpCoordinatorsTest extends UnitTestCase {

    private Connection $connectionMock;

    protected function setUp(): void {
      parent::setUp();
      $this->connectionMock = $this->createMock(Connection::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function buildCoordinators(): NlpCoordinators {
      return new NlpCoordinators($this->connectionMock);
    }

    private function buildSelectMock(StatementInterface $statementMock): Select {
      $selectMock = $this->createMock(Select::class);
      $selectMock->method('fields')->willReturnSelf();
      $selectMock->method('condition')->willReturnSelf();
      $selectMock->method('execute')->willReturn($statementMock);
      return $selectMock;
    }

    private function buildInsertMock(): Insert {
      $insertMock = $this->createMock(Insert::class);
      $insertMock->method('fields')->willReturnSelf();
      $insertMock->method('execute')->willReturn('1');
      return $insertMock;
    }

    private function buildDeleteMock(): Delete {
      $deleteMock = $this->createMock(Delete::class);
      $deleteMock->method('condition')->willReturnSelf();
      $deleteMock->method('execute')->willReturn(1);
      return $deleteMock;
    }

    private function baseCoordinator(): array {
      return [
        'cIndex'       => 5,
        'committee'    => 'Denver',
        'hd'           => 6,
        'scope'        => 'committee',
        'precinctList' => '',
        'mcid'         => 42,
      ];
    }

    // -------------------------------------------------------------------------
    // createCoordinator
    // -------------------------------------------------------------------------

    public function testCreateCoordinatorCallsInsert(): void {
      $insertMock = $this->buildInsertMock();
      $insertMock->expects($this->once())->method('execute')->willReturn('1');
      $this->connectionMock->method('insert')->willReturn($insertMock);
      $this->buildCoordinators()->createCoordinator(['committee' => 'Denver', 'hd' => 6]);
      $this->assertTrue(TRUE);
    }

    public function testCreateCoordinatorExceptionHandledGracefully(): void {
      $this->connectionMock->method('insert')->willThrowException(new \Exception('DB error'));
      $this->buildCoordinators()->createCoordinator(['committee' => 'Denver']);
      $this->assertTrue(TRUE);
    }

    // -------------------------------------------------------------------------
    // getCoordinators
    // -------------------------------------------------------------------------

    public function testGetCoordinatorsReturnsCoordinatorsKeyedByCIndex(): void {
      $coordinator = $this->baseCoordinator();
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getCoordinators('Denver');
      $this->assertArrayHasKey(5, $result);
      $this->assertSame('Denver', $result[5]['committee']);
    }

    public function testGetCoordinatorsEmptyResultReturnsEmptyArray(): void {
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturn(false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $this->assertSame([], $this->buildCoordinators()->getCoordinators('Denver'));
    }

    public function testGetCoordinatorsExceptionReturnsEmptyArray(): void {
      $selectMock = $this->createMock(Select::class);
      $selectMock->method('fields')->willReturnSelf();
      $selectMock->method('condition')->willReturnSelf();
      $selectMock->method('execute')->willThrowException(new \Exception('DB error'));
      $this->connectionMock->method('select')->willReturn($selectMock);
      $this->assertSame([], $this->buildCoordinators()->getCoordinators('Denver'));
    }

    // -------------------------------------------------------------------------
    // deleteCoordinator
    // -------------------------------------------------------------------------

    public function testDeleteCoordinatorCallsDelete(): void {
      $deleteMock = $this->buildDeleteMock();
      $deleteMock->expects($this->once())->method('execute')->willReturn(1);
      $this->connectionMock->method('delete')->willReturn($deleteMock);
      $this->buildCoordinators()->deleteCoordinator(5);
      $this->assertTrue(TRUE);
    }

    public function testDeleteCoordinatorExceptionHandledGracefully(): void {
      $this->connectionMock->method('delete')->willThrowException(new \Exception('DB error'));
      $this->buildCoordinators()->deleteCoordinator(5);
      $this->assertTrue(TRUE);
    }

    // -------------------------------------------------------------------------
    // duplicateScope
    // -------------------------------------------------------------------------

    public function testDuplicateScopeCommitteeExistsReturnsTrue(): void {
      $committeeCoordinators = ['committee' => ['cIndex' => 5]];
      $this->assertTrue($this->buildCoordinators()->duplicateScope('committee', '', $committeeCoordinators));
    }

    public function testDuplicateScopeCommitteeMissingReturnsFalse(): void {
      $this->assertFalse($this->buildCoordinators()->duplicateScope('committee', '', []));
    }

    public function testDuplicateScopeCountyInTheHdExistsReturnsTrue(): void {
      $committeeCoordinators = ['county' => [21 => ['Cass' => ['cIndex' => 5]]]];
      $this->assertTrue($this->buildCoordinators()->duplicateScope('county', '21', $committeeCoordinators, 'Cass'));
    }

    public function testDuplicateScopeSameCountyInAnotherHdReturnsFalse(): void {
      $committeeCoordinators = ['county' => [21 => ['Cass' => ['cIndex' => 5]]]];
      $this->assertFalse($this->buildCoordinators()->duplicateScope('county', '22', $committeeCoordinators, 'Cass'));
    }

    public function testDuplicateScopeHdExistsReturnsTrue(): void {
      $committeeCoordinators = ['hd' => [6 => ['cIndex' => 5]]];
      $this->assertTrue($this->buildCoordinators()->duplicateScope('hd', '6', $committeeCoordinators));
    }

    public function testDuplicateScopeHdMissingReturnsFalse(): void {
      $this->assertFalse($this->buildCoordinators()->duplicateScope('hd', '6', []));
    }

    public function testDuplicateScopePrecinctExistsReturnsTrue(): void {
      $committeeCoordinators = ['pct' => ['6.1' => ['cIndex' => 5]]];
      $this->assertTrue($this->buildCoordinators()->duplicateScope('precinct', '6.1', $committeeCoordinators));
    }

    public function testDuplicateScopePrecinctMissingReturnsFalse(): void {
      $this->assertFalse($this->buildCoordinators()->duplicateScope('precinct', '6.1', []));
    }

    // -------------------------------------------------------------------------
    // getAllCoordinators
    // -------------------------------------------------------------------------

    public function testGetAllCoordinatorsCommitteeScopeOrganizesUnderCommitteeKey(): void {
      $coordinator = $this->baseCoordinator();
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAllCoordinators('Denver');
      $this->assertArrayHasKey('Denver', $result);
      $this->assertArrayHasKey('committee', $result['Denver']);
    }

    public function testGetAllCoordinatorsHdScopeOrganizesUnderHdKey(): void {
      $coordinator = array_merge($this->baseCoordinator(), ['scope' => 'hd', 'hd' => 6]);
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAllCoordinators('Denver');
      $this->assertArrayHasKey('hd', $result['Denver']);
      $this->assertArrayHasKey(6, $result['Denver']['hd']);
    }

    public function testGetAllCoordinatorsPrecinctScopeOrganizesUnderPctKey(): void {
      $coordinator = array_merge($this->baseCoordinator(), [
        'scope'        => 'precinct',
        'precinctList' => '6.1,6.2',
      ]);
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAllCoordinators('Denver');
      $this->assertArrayHasKey('pct', $result['Denver']);
      $this->assertArrayHasKey('6.1', $result['Denver']['pct']);
      $this->assertArrayHasKey('6.2', $result['Denver']['pct']);
    }

    public function testGetAllCoordinatorsFirstEntryWinsForDuplicatePrecinct(): void {
      $first  = array_merge($this->baseCoordinator(), ['cIndex' => 5, 'scope' => 'precinct', 'precinctList' => '6.1']);
      $second = array_merge($this->baseCoordinator(), ['cIndex' => 9, 'scope' => 'precinct', 'precinctList' => '6.1']);
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($first, $second, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAllCoordinators('Denver');
      $this->assertSame(5, $result['Denver']['pct']['6.1']['cIndex']);
    }

    public function testGetAllCoordinatorsNoCommitteeFilterReturnsAll(): void {
      $coordinator = $this->baseCoordinator();
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $selectMock = $this->createMock(Select::class);
      $selectMock->method('fields')->willReturnSelf();
      $selectMock->expects($this->never())->method('condition');
      $selectMock->method('execute')->willReturn($stmtMock);
      $this->connectionMock->method('select')->willReturn($selectMock);
      $result = $this->buildCoordinators()->getAllCoordinators();
      $this->assertArrayHasKey('Denver', $result);
    }

    public function testGetAllCoordinatorsExceptionReturnsEmptyArray(): void {
      $selectMock = $this->createMock(Select::class);
      $selectMock->method('fields')->willReturnSelf();
      $selectMock->method('condition')->willReturnSelf();
      $selectMock->method('execute')->willThrowException(new \Exception('DB error'));
      $this->connectionMock->method('select')->willReturn($selectMock);
      $this->assertSame([], $this->buildCoordinators()->getAllCoordinators('Denver'));
    }

    // -------------------------------------------------------------------------
    // getAssignedCoordinator
    // -------------------------------------------------------------------------

    public function testGetAssignedCoordinatorMatchesByPrecinct(): void {
      $coordinator = array_merge($this->baseCoordinator(), ['scope' => 'precinct', 'precinctList' => '6.1']);
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAssignedCoordinator([
        'committee' => 'Denver', 'hd' => 6, 'precinct' => '6.1',
      ]);
      $this->assertSame(5, $result['cIndex']);
    }

    public function testGetAssignedCoordinatorFallsBackToHd(): void {
      $coordinator = array_merge($this->baseCoordinator(), ['scope' => 'hd', 'hd' => 6]);
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAssignedCoordinator([
        'committee' => 'Denver', 'hd' => 6, 'precinct' => '9.9',
      ]);
      $this->assertSame(5, $result['cIndex']);
    }

    public function testGetAssignedCoordinatorFallsBackToCommittee(): void {
      $coordinator = $this->baseCoordinator();
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAssignedCoordinator([
        'committee' => 'Denver', 'hd' => 99, 'precinct' => '9.9',
      ]);
      $this->assertSame(5, $result['cIndex']);
    }

    private function assignedFrom(array $coordinators, array $nl): array {
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls(...[...$coordinators, false]);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      return $this->buildCoordinators()->getAssignedCoordinator($nl);
    }

    private function countyCoordinator(int $cIndex, int $hd, string $county): array {
      return array_merge($this->baseCoordinator(),
        ['cIndex' => $cIndex, 'scope' => 'county', 'hd' => $hd, 'county' => $county]);
    }

    public function testGetAssignedCoordinatorMatchesByCountyWithinTheHd(): void {
      $result = $this->assignedFrom([
        array_merge($this->baseCoordinator(), ['cIndex' => 1, 'scope' => 'hd', 'hd' => 21]),
        $this->countyCoordinator(2, 21, 'Cass'),
      ], ['committee' => 'Denver', 'hd' => 21, 'precinct' => '9.9', 'county' => 'Cass']);
      $this->assertSame(2, $result['cIndex']);
    }

    public function testGetAssignedCoordinatorPrefersThePrecinctToTheCounty(): void {
      $result = $this->assignedFrom([
        $this->countyCoordinator(2, 21, 'Cass'),
        array_merge($this->baseCoordinator(), ['cIndex' => 3, 'scope' => 'precinct', 'precinctList' => '2101']),
      ], ['committee' => 'Denver', 'hd' => 21, 'precinct' => '2101', 'county' => 'Cass']);
      $this->assertSame(3, $result['cIndex']);
    }

    public function testGetAssignedCoordinatorIgnoresTheCountyInAnotherHd(): void {
      $result = $this->assignedFrom([
        $this->countyCoordinator(2, 22, 'Cass'),
        array_merge($this->baseCoordinator(), ['cIndex' => 1, 'scope' => 'hd', 'hd' => 21]),
      ], ['committee' => 'Denver', 'hd' => 21, 'precinct' => '9.9', 'county' => 'Cass']);
      $this->assertSame(1, $result['cIndex']);
    }

    public function testGetAssignedCoordinatorWithoutACountySkipsCountyCoordinators(): void {
      $result = $this->assignedFrom([
        $this->countyCoordinator(2, 21, 'Cass'),
        array_merge($this->baseCoordinator(), ['cIndex' => 1, 'scope' => 'hd', 'hd' => 21]),
      ], ['committee' => 'Denver', 'hd' => 21, 'precinct' => '9.9']);
      $this->assertSame(1, $result['cIndex']);
    }

    public function testGetAssignedCoordinatorNoMatchReturnsEmptyArray(): void {
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturn(false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getAssignedCoordinator([
        'committee' => 'Denver', 'hd' => 6, 'precinct' => '6.1',
      ]);
      $this->assertSame([], $result);
    }

    // -------------------------------------------------------------------------
    // getCoordinator
    // -------------------------------------------------------------------------

    public function testGetCoordinatorRemapsRegionKeysAndReturnsCoordinator(): void {
      $coordinator = $this->baseCoordinator();
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getCoordinator([
        'committee' => 'Denver', 'hd' => 6, 'pct' => '6.1',
      ]);
      $this->assertSame(5, $result['cIndex']);
    }

    // -------------------------------------------------------------------------
    // getCoordinatorById
    // -------------------------------------------------------------------------

    public function testGetCoordinatorByIdReturnsCoordinatorsKeyedByCIndex(): void {
      $coordinator = $this->baseCoordinator();
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getCoordinatorById(42);
      $this->assertArrayHasKey(5, $result);
      $this->assertSame(42, $result[5]['mcid']);
    }

    public function testGetCoordinatorByIdSkipsRowsWithEmptyMcid(): void {
      $coordinator = array_merge($this->baseCoordinator(), ['mcid' => 0]);
      $stmtMock = $this->createMock(StatementInterface::class);
      $stmtMock->method('fetchAssoc')->willReturnOnConsecutiveCalls($coordinator, false);
      $this->connectionMock->method('select')->willReturn($this->buildSelectMock($stmtMock));
      $result = $this->buildCoordinators()->getCoordinatorById(0);
      $this->assertSame([], $result);
    }

    public function testGetCoordinatorByIdExceptionReturnsEmptyArray(): void {
      $selectMock = $this->createMock(Select::class);
      $selectMock->method('fields')->willReturnSelf();
      $selectMock->method('condition')->willReturnSelf();
      $selectMock->method('execute')->willThrowException(new \Exception('DB error'));
      $this->connectionMock->method('select')->willReturn($selectMock);
      $this->assertSame([], $this->buildCoordinators()->getCoordinatorById(42));
    }

  }

}
