<?php

namespace Drupal\Tests\nlpservices\Unit\Service {

  use Drupal\nlpservices\HouseDistrict;
  use Drupal\Tests\UnitTestCase;

  class HouseDistrictTest extends UnitTestCase {

    public function testSortListPutsNumbersAndSubdistrictsInNaturalOrder(): void {
      $this->assertSame(['2', '4', '4A', '4B', '9', '10', '47'],
        HouseDistrict::sortList(['10', '4B', '2', '47', '4A', '9', '4']));
    }

    public function testSortListSortsNumbersAndNumericStringsTogether(): void {
      $this->assertSame([2, '9', 10], HouseDistrict::sortList([10, '9', 2]));
    }

    public function testSortRecordsKeepsKeysAndTheOrderWithinAnHd(): void {
      $records = [
        5 => ['hd' => '10', 'name' => 'A'],
        6 => ['hd' => '9', 'name' => 'B'],
        7 => ['hd' => '10', 'name' => 'C'],
        8 => ['hd' => '9', 'name' => 'D'],
      ];
      $this->assertSame([6, 8, 5, 7], array_keys(HouseDistrict::sortRecords($records)));
    }

    public function testSortRecordsUsesTheNamedField(): void {
      $turfs = [1 => ['turfHd' => '4B'], 2 => ['turfHd' => '4A']];
      $this->assertSame([2, 1], array_keys(HouseDistrict::sortRecords($turfs, 'turfHd')));
    }

    public function testIsKnown(): void {
      $this->assertTrue(HouseDistrict::isKnown('4A'));
      $this->assertTrue(HouseDistrict::isKnown(7));
      $this->assertFalse(HouseDistrict::isKnown(''));
      $this->assertFalse(HouseDistrict::isKnown(NULL));
      $this->assertFalse(HouseDistrict::isKnown(0));
      $this->assertFalse(HouseDistrict::isKnown('0'));
      $this->assertFalse(HouseDistrict::isKnown('Unknown'));
    }

    public function testIsWellFormed(): void {
      $this->assertTrue(HouseDistrict::isWellFormed('7'));
      $this->assertTrue(HouseDistrict::isWellFormed('47'));
      $this->assertTrue(HouseDistrict::isWellFormed('4A'));
      $this->assertFalse(HouseDistrict::isWellFormed('N/A'));
      $this->assertFalse(HouseDistrict::isWellFormed('0'));
      $this->assertFalse(HouseDistrict::isWellFormed('HD 4'));
    }

  }

}
