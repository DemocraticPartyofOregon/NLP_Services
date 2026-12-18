<?php

namespace Drupal\nlpservices\Form;

use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\NlpTurfs;

/**
 * Narrows a turf list to a single precinct, for the turf forms that already
 * narrow by HD (DeleteTurfForm, DeliverTurfForm, DisplayTurfsForm).  On a
 * site organized by legislative district (North Dakota), the list is
 * narrowed by county instead of by HD, and then by precinct.
 */
trait TurfPrecinctFilterTrait
{

  /**
   * buildCountyOptions
   *
   * Builds the county select options from the counties of the turfs in the
   * committee, and saves them in the session.  On a site organized by county
   * there are none.  Call it before buildPrecinctOptions(), which
   * narrows the precincts to the selected county.
   *
   * @param NlpTurfs $turfsObj
   * @param NlpSessionData $sessionDataObj
   * @param string $committee
   * @param string $currentHd - The selected HD, or '' for all HDs.
   * @return array - [$countyOptions, $currentCountyIndex]
   */
  protected function buildCountyOptions(NlpTurfs $turfsObj, NlpSessionData $sessionDataObj,
                                        string $committee, string $currentHd): array
  {
    $counties = $sessionDataObj->isOrganizedByLd() ? $turfsObj->getTurfCountyNames($committee, $currentHd) : [];
    return $sessionDataObj->setNewCounties($counties);
  }

  /**
   * buildPrecinctOptions
   *
   * Builds the precinct select options for the selected HD and saves them in
   * the session.  When the HD is 0 (all HDs), the options are every precinct in the
   * committee with turfs; otherwise only the precincts in that HD, and in the
   * selected county if there is one.  The first option is always 'All'.
   *
   * @param NlpTurfs $turfsObj
   * @param NlpSessionData $sessionDataObj
   * @param string $committee
   * @param string $currentHd - The selected HD, or '' for all HDs.
   * @return array - [$pctOptions, $currentPctIndex]
   */
  protected function buildPrecinctOptions(NlpTurfs $turfsObj, NlpSessionData $sessionDataObj,
                                          string $committee, string $currentHd): array
  {
    $currentCounty = $sessionDataObj->getSavedCounty();
    $pctNames = array_filter($turfsObj->getTurfPrecinctNames($committee, $currentHd, $currentCounty), 'strlen');
    $pctOptions = array_merge(['All'], array_values($pctNames));
    $sessionDataObj->setNewDistricts($sessionDataObj->getHdOptions(), $pctOptions);
    $currentPctIndex = $sessionDataObj->getSavedPrecinctIndex();
    // A stale index (e.g., the precinct no longer has turfs) falls back to 'All'.
    if (!isset($pctOptions[$currentPctIndex])) {
      $sessionDataObj->savePrecinctIndex(0);
      $currentPctIndex = 0;
    }
    return [$pctOptions, $currentPctIndex];
  }

  /**
   * filterTurfsByPrecinct
   *
   * Keeps only the turfs in the selected county and precinct.  Returns the
   * list unchanged when 'All' counties and 'All' precincts are selected.
   *
   * @param array $turfArray - Turf records keyed by turfIndex.
   * @param NlpSessionData $sessionDataObj
   * @return array
   */
  protected function filterTurfsByPrecinct(array $turfArray, NlpSessionData $sessionDataObj): array
  {
    $currentCounty = $sessionDataObj->getSavedCounty();
    if ($currentCounty !== '') {
      $turfArray = array_filter($turfArray, fn($turf) => (string)($turf['turfCounty'] ?? '') === $currentCounty);
    }
    $currentPct = $sessionDataObj->getSavedPct();
    if ($currentPct === '') {
      return $turfArray;
    }
    return array_filter($turfArray, fn($turf) => (string)($turf['turfPrecinct'] ?? '') === $currentPct);
  }

  /**
   * getHdTurfs
   *
   * Returns the turfs in the selected HD.  HD 0 means all HDs, but those turfs
   * are loaded only when 'All' is one of the HD options, which it is only when
   * the committee has fewer than TURF_ALL_MAX turfs.
   *
   * @param NlpTurfs $turfsObj
   * @param NlpSessionData $sessionDataObj
   * @param string $committee
   * @param string $currentHd - The selected HD, or '' for all HDs.
   * @param bool $includeRemovedNls - Include turfs whose NL is not in the NLs table.
   * @return array - Turf records keyed by turfIndex.
   */
  protected function getHdTurfs(NlpTurfs $turfsObj, NlpSessionData $sessionDataObj, string $committee,
                                string $currentHd, bool $includeRemovedNls = FALSE): array
  {
    if (empty($currentHd) && !in_array('All', $sessionDataObj->getHdOptions(), TRUE)) {
      return [];
    }
    return $turfsObj->getTurfs($committee, $currentHd, $includeRemovedNls);
  }

}
