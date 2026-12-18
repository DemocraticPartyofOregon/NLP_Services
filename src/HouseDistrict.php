<?php

namespace Drupal\nlpservices;

/**
 * A state house district is a string, not a number: North Dakota's
 * legislative districts 4 and 9 are divided into the house subdistricts 4A,
 * 4B, 9A and 9B.  HDs are put in natural order (4, 4A, 4B, 5, 10), which for
 * Oregon's numbered HDs is numeric order.
 */
class HouseDistrict
{

  /**
   * compare
   *
   * @param mixed $hd1
   * @param mixed $hd2
   * @return int - <0, 0 or >0, for usort().
   */
  public static function compare(mixed $hd1, mixed $hd2): int
  {
    return strnatcasecmp((string)$hd1, (string)$hd2);
  }

  /**
   * sortList
   *
   * @param array $hds - HD values.
   * @return array - The HDs in natural order, reindexed from 0.
   */
  public static function sortList(array $hds): array
  {
    usort($hds, [self::class, 'compare']);
    return $hds;
  }

  /**
   * sortRecords
   *
   * Puts records in natural HD order, keeping the keys and, for records in
   * the same HD, the order they were in (a query's order by precinct, name).
   *
   * @param array $records
   * @param string $field - The HD field of the records.
   * @return array
   */
  public static function sortRecords(array $records, string $field = 'hd'): array
  {
    uasort($records, fn($record1, $record2) => self::compare($record1[$field] ?? '', $record2[$field] ?? ''));
    return $records;
  }

  /**
   * isKnown
   *
   * @param mixed $hd
   * @return bool - FALSE for no HD: empty, 0 or 'Unknown' (a Drupal account
   *   whose HD isn't known).
   */
  public static function isKnown(mixed $hd): bool
  {
    $hd = trim((string)$hd);
    return $hd !== '' && $hd !== '0' && $hd !== 'Unknown';
  }

  /**
   * isWellFormed
   *
   * @param mixed $hd
   * @return bool - TRUE for a number, optionally followed by a subdistrict
   *   letter (7, 4A).
   */
  public static function isWellFormed(mixed $hd): bool
  {
    return (bool)preg_match('/^\d{1,3}[A-Za-z]?$/', trim((string)$hd)) && self::isKnown($hd);
  }

}
