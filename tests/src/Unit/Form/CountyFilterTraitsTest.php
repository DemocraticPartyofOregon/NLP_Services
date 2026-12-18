<?php

declare(strict_types=1);

namespace Drupal\Tests\nlpservices\Unit\Form;

use Drupal\nlpservices\Form\TurfPrecinctFilterTrait;
use Drupal\nlpservices\Form\UserCountyFilterTrait;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\NlpTurfs;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The county filter of the turf and user forms, on a site organized by HD
 * (North Dakota), where an HD contains parts of several counties.
 */
#[Group('nlpservices')]
class CountyFilterTraitsTest extends UnitTestCase {

  private NlpSessionData&MockObject $sessionDataMock;
  private NlpTurfs&MockObject $turfsMock;
  private NlpNls&MockObject $nlsMock;

  protected function setUp(): void {
    parent::setUp();
    $this->sessionDataMock = $this->createMock(NlpSessionData::class);
    $this->turfsMock = $this->createMock(NlpTurfs::class);
    $this->nlsMock = $this->createMock(NlpNls::class);
  }

  private function turfFilter(): object {
    return new class {
      use TurfPrecinctFilterTrait {
        buildCountyOptions as public;
        buildPrecinctOptions as public;
        filterTurfsByPrecinct as public;
      }
    };
  }

  private function userFilter(): object {
    return new class {
      use UserCountyFilterTrait {
        filterUsersByCounty as public;
      }
    };
  }

  // -------------------------------------------------------------------------
  // TurfPrecinctFilterTrait
  // -------------------------------------------------------------------------

  public function testBuildCountyOptionsUsesTheTurfCountiesInTheHd(): void {
    $this->sessionDataMock->method('isOrganizedByLd')->willReturn(TRUE);
    $this->turfsMock->expects($this->once())->method('getTurfCountyNames')
      ->with('Region 3', '7')->willReturn(['Burleigh', 'Cass']);
    $this->sessionDataMock->expects($this->once())->method('setNewCounties')
      ->with(['Burleigh', 'Cass'])->willReturn([['All', 'Burleigh', 'Cass'], 1]);

    $result = $this->turfFilter()->buildCountyOptions($this->turfsMock, $this->sessionDataMock, 'Region 3', '7');
    $this->assertSame([['All', 'Burleigh', 'Cass'], 1], $result);
  }

  public function testBuildCountyOptionsSkipsTheQueryWhenOrganizedByCounty(): void {
    $this->sessionDataMock->method('isOrganizedByLd')->willReturn(FALSE);
    $this->turfsMock->expects($this->never())->method('getTurfCountyNames');
    $this->sessionDataMock->expects($this->once())->method('setNewCounties')
      ->with([])->willReturn([[], 0]);

    $result = $this->turfFilter()->buildCountyOptions($this->turfsMock, $this->sessionDataMock, 'Lane', '7');
    $this->assertSame([[], 0], $result);
  }

  public function testBuildPrecinctOptionsListsOnlyTheSelectedCountysPrecincts(): void {
    $this->sessionDataMock->method('getSavedCounty')->willReturn('Cass');
    $this->sessionDataMock->method('getHdOptions')->willReturn(['All', 7]);
    $this->turfsMock->expects($this->once())->method('getTurfPrecinctNames')
      ->with('Region 3', '7', 'Cass')->willReturn(['07-2' => '07-2']);

    [$pctOptions] = $this->turfFilter()->buildPrecinctOptions($this->turfsMock, $this->sessionDataMock, 'Region 3', '7');
    $this->assertSame(['All', '07-2'], $pctOptions);
  }

  public function testFilterTurfsKeepsOnlyTheSelectedCounty(): void {
    $this->sessionDataMock->method('getSavedCounty')->willReturn('Cass');
    $this->sessionDataMock->method('getSavedPct')->willReturn('');
    $turfs = [
      1 => ['turfCounty' => 'Cass', 'turfPrecinct' => '07-1'],
      2 => ['turfCounty' => 'Burleigh', 'turfPrecinct' => '07-5'],
      3 => ['turfCounty' => 'Cass', 'turfPrecinct' => '07-2'],
      4 => ['turfCounty' => NULL, 'turfPrecinct' => '07-3'],
    ];

    $result = $this->turfFilter()->filterTurfsByPrecinct($turfs, $this->sessionDataMock);
    $this->assertSame([1, 3], array_keys($result));
  }

  public function testFilterTurfsByCountyAndPrecinct(): void {
    $this->sessionDataMock->method('getSavedCounty')->willReturn('Cass');
    $this->sessionDataMock->method('getSavedPct')->willReturn('07-2');
    $turfs = [
      1 => ['turfCounty' => 'Cass', 'turfPrecinct' => '07-1'],
      3 => ['turfCounty' => 'Cass', 'turfPrecinct' => '07-2'],
    ];

    $result = $this->turfFilter()->filterTurfsByPrecinct($turfs, $this->sessionDataMock);
    $this->assertSame([3], array_keys($result));
  }

  public function testFilterTurfsWithoutACountyKeepsEveryCounty(): void {
    $this->sessionDataMock->method('getSavedCounty')->willReturn('');
    $this->sessionDataMock->method('getSavedPct')->willReturn('');
    $turfs = [
      1 => ['turfCounty' => 'Cass', 'turfPrecinct' => '07-1'],
      2 => ['turfPrecinct' => '07-5'],
    ];

    $this->assertSame($turfs, $this->turfFilter()->filterTurfsByPrecinct($turfs, $this->sessionDataMock));
  }

  // -------------------------------------------------------------------------
  // UserCountyFilterTrait
  // -------------------------------------------------------------------------

  private function users(): array {
    return [
      10 => ['uid' => 10, 'mcid' => 101, 'hd' => 7],
      11 => ['uid' => 11, 'mcid' => 102, 'hd' => 7],
      12 => ['uid' => 12, 'mcid' => NULL, 'hd' => 7],
      13 => ['uid' => 13, 'mcid' => 103, 'hd' => 7],
    ];
  }

  public function testFilterUsersByCountyUsesTheirNlRecordsCounty(): void {
    $this->sessionDataMock->method('isOrganizedByLd')->willReturn(TRUE);
    $this->nlsMock->expects($this->once())->method('getCountiesByMcid')->with('Region 3')
      ->willReturn([101 => 'Cass', 102 => 'Burleigh', 103 => 'Cass']);
    $this->sessionDataMock->expects($this->once())->method('setNewCounties')
      ->with(['Burleigh', 'Cass'])->willReturn([['All', 'Burleigh', 'Cass'], 2]);
    $this->sessionDataMock->method('getSavedCounty')->willReturn('Cass');

    [$users, $countyOptions, $countyIndex] = $this->userFilter()
      ->filterUsersByCounty($this->nlsMock, $this->sessionDataMock, 'Region 3', $this->users());
    $this->assertSame([10, 13], array_keys($users));
    $this->assertSame(['All', 'Burleigh', 'Cass'], $countyOptions);
    $this->assertSame(2, $countyIndex);
    // The user arrays are unchanged, so they can still be saved as they are.
    $this->assertSame($this->users()[10], $users[10]);
  }

  public function testFilterUsersByCountyKeepsEveryUserForAllCounties(): void {
    $this->sessionDataMock->method('isOrganizedByLd')->willReturn(TRUE);
    $this->nlsMock->method('getCountiesByMcid')->willReturn([101 => 'Cass']);
    $this->sessionDataMock->method('setNewCounties')->willReturn([['All', 'Cass'], 0]);
    $this->sessionDataMock->method('getSavedCounty')->willReturn('');

    [$users] = $this->userFilter()
      ->filterUsersByCounty($this->nlsMock, $this->sessionDataMock, 'Region 3', $this->users());
    $this->assertSame($this->users(), $users);
  }

  public function testFilterUsersByCountyDoesNothingWhenOrganizedByCounty(): void {
    $this->sessionDataMock->method('isOrganizedByLd')->willReturn(FALSE);
    $this->nlsMock->expects($this->never())->method('getCountiesByMcid');
    $this->sessionDataMock->expects($this->once())->method('setNewCounties')
      ->with([])->willReturn([[], 0]);

    $result = $this->userFilter()
      ->filterUsersByCounty($this->nlsMock, $this->sessionDataMock, 'Lane', $this->users());
    $this->assertSame([$this->users(), [], 0], $result);
  }

}
