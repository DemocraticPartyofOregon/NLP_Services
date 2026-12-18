<?php

namespace Drupal\nlpservices\Form;

use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpSessionData;

/**
 * Narrows a list of Drupal users to a county within the selected HD, for the
 * user account forms on a site organized by HD (North Dakota).  Accounts
 * don't hold a county, so each user's is taken from their NL record.
 */
trait UserCountyFilterTrait
{

  /**
   * filterUsersByCounty
   *
   * Builds the county select options from the counties of the users (who
   * should already be narrowed to the selected HD), saves them in the
   * session, and keeps only the users in the selected county.  On a site
   * organized by county there are no options and the users are unchanged.
   *
   * @param NlpNls $nlsObj
   * @param NlpSessionData $sessionDataObj
   * @param string $committee
   * @param array $users - User arrays keyed by uid.
   * @return array - [$users, $countyOptions, $currentCountyIndex]
   */
  protected function filterUsersByCounty(NlpNls $nlsObj, NlpSessionData $sessionDataObj,
                                         string $committee, array $users): array
  {
    if (!$sessionDataObj->isOrganizedByHd()) {
      [$countyOptions, $currentCountyIndex] = $sessionDataObj->setNewCounties([]);
      return [$users, $countyOptions, $currentCountyIndex];
    }
    $countiesByMcid = $nlsObj->getCountiesByMcid($committee);
    $userCounty = fn(array $user) => (string)($countiesByMcid[$user['mcid'] ?? ''] ?? '');
    $counties = [];
    foreach ($users as $user) {
      $county = $userCounty($user);
      if ($county !== '') {
        $counties[$county] = $county;
      }
    }
    ksort($counties);
    [$countyOptions, $currentCountyIndex] = $sessionDataObj->setNewCounties(array_values($counties));
    $currentCounty = $sessionDataObj->getSavedCounty();
    if ($currentCounty !== '') {
      $users = array_filter($users, fn(array $user) => $userCounty($user) === $currentCounty);
    }
    return [$users, $countyOptions, $currentCountyIndex];
  }

}
