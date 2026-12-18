<?php

namespace Drupal\nlpservices;

use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\Core\TempStore\PrivateTempStore;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal;

class NlpSessionData
{
  protected PrivateTempStoreFactory $tempStoreObj;
  protected DrupalUser $drupalUser;
  protected PrivateTempStore $sessionDataObj;
  protected NlpConfiguration $nlpConfigurationObj;
  protected RequestStack $requestStack;

  public function __construct(
    PrivateTempStoreFactory $tempStoreObj,
    DrupalUser $drupalUser,
    NlpConfiguration $nlpConfigurationObj,
    RequestStack $requestStack,
  ) {
    $this->tempStoreObj = $tempStoreObj;
    $this->drupalUser = $drupalUser;
    $this->nlpConfigurationObj = $nlpConfigurationObj;
    $this->requestStack = $requestStack;

    $this->sessionDataObj = $this->tempStoreObj->get('nlpservices.session_data');
  }

  public static function create(ContainerInterface $container): NlpSessionData
  {
    return new static(
      $container->get('tempstore.private'),
      $container->get('nlpservices.drupal_user'),
      $container->get('nlpservices.configuration'),
      $container->get('request_stack'),
    );
  }

  /**
   * getCommittee
   *
   * Returns the VoteBuilder committee the current user is working in.  It
   * starts as the committee on the user's account (field_committee).  An
   * admin can change the committee they are working in, which permits them
   * to support any committee.
   *
   * @return string
   */
  public function getCommittee(): string
  {
    $committee = (string) $this->get('Committee');
    $currentUser = $this->drupalUser->getCurrentUser();
    $admin = $this->drupalUser->isNlpAdminUser();
    if(empty($committee)) {
      $committee = empty($currentUser['committee']) ? '' : $currentUser['committee'];
      $this->set('Committee', $committee);
    } elseif(!$admin && $committee != $currentUser['committee']) {
      $committee = $currentUser['committee'];
      $this->set('Committee', $committee);
    }
    return $committee;
  }

  /**
   * setVoterContactMethod
   * 
   * Sets the contact method for a voter.
   *
   * @param array $method - An array with the contact method data.
   *   Example: ['vanid' => '123456', 'name' => 'Phone', 'code' => 1]
   */
  public function setVoterContactMethod(array $method): void
  {
    $voterContactMethods = $this->get('voterContactMethods');
    $voterContactMethods[$method['vanid']] = $method;
    $this->set('voterContactMethods', $voterContactMethods);
  }

  /**
   * setDefaultVoterContactMethod
   * 
   * Sets the default contact method and applies it to every voter, replacing
   * any contact method chosen for a single voter.
   *
   * @param array $method - An array with the contact method data.
   *   Example: ['code' => 1, 'name' => 'Phone']
   */
  public function setDefaultVoterContactMethod(array $method): void
  {
    $this->set('defaultVoterContactMethod', $method);
    $this->set('voterContactMethods', []);
  }

  /**
   * getVoterContactMethod
   * 
   * Returns the voter contact method for a voter.  Defaults to the default
   * contact method, or Walk if no default is set.
   *
   * @param int $vanid - The Voter Access Number (VANID) of the voter.
   * @return array - An array with the contact method data.
   *   Example: ['vanid' => '123456', 'name' => 'Phone', 'code' => 1]
   */
  public function getVoterContactMethod(int $vanid): array
  {
    $voterContactMethods = $this->get('voterContactMethods');
    if(!empty($voterContactMethods[$vanid])) {
      return $voterContactMethods[$vanid];
    }
    $defaultVoterContactMethod = $this->get('defaultVoterContactMethod');
    if(!empty($defaultVoterContactMethod)) {
      return [
        'vanid' => $vanid,
        'name' => $defaultVoterContactMethod['name'],
        'code' => $defaultVoterContactMethod['code'],
      ];
    }
    // The codes are VAN contact type ids, so look up the configured Walk code
    // rather than assuming one.  Use the first configured method if there is
    // no Walk.
    $contactMethods = $this->nlpConfigurationObj->getContactMethods();
    $code = array_search('Walk', $contactMethods);
    if($code === FALSE) {
      $code = array_key_first($contactMethods) ?? 0;
    }
    return ['vanid' => $vanid, 'name' => $contactMethods[$code] ?? '', 'code' => $code];
  }

  /**
   * setNewDistricts
   * 
   * Sets the new districts for the session.  It remembers the session and
   * restores the hd and precinct focus for the coordinator.  It helps reduce
   * keystrokes for managing NLs and turfs.  The indexes for hd and precinct are
   * saved in the session and record the focus of the last session.
   *
   * The method saves the district information in the temp store.  The key is 'selectedDistricts'.
   * The value is:
   *     'selectedHdIndex' => 0, // The index of the selected house district, nonzero if not the first time.
   *     'selectedPrecinctIndex' => 0, // The index of the selected precinct, nonzero if not the first time.
   *     'districtList' => $districtList, // Associative array of hd values and hd names.
   *     'pctList' => $pctList, // Associative array of precinct names for each hd.
   *
   * @param array $districtList - An array of house district names.
   * @param array $pctList - An array of precinct names for each house district.
   * @return void
   */
  public function setNewDistricts(array $districtList, array $pctList=[]): void
  {
    $savedDistricts = $this->get('selectedDistricts');
    if(!empty($savedDistricts['districtList'])) {
      $selectedHdIndex = $savedDistricts['selectedHdIndex'];
      $savedHd = (!empty($savedDistricts['districtList'][$selectedHdIndex])) ? $savedDistricts['districtList'][$selectedHdIndex] : 0;
      $newHdIndex = array_search($savedHd, $districtList);
      if($newHdIndex !== FALSE) {
        $savedDistricts['selectedHdIndex'] = $newHdIndex;
        $savedDistricts['districtList'] = $districtList;
        if(!empty($pctList)) {
          $savedPctIndex = $savedDistricts['selectedPrecinctIndex'] ?? 0;
          $savedPct = (!empty($savedDistricts['pctList'][$savedPctIndex])) ? $savedDistricts['pctList'][$savedPctIndex] : '';
          $savedDistricts['pctList'] = $pctList;
          if(!empty($savedPct)) {
            $newPctIndex = array_search($savedPct, $pctList);
            $savedDistricts['selectedPrecinctIndex'] = ($newPctIndex !== FALSE) ? $newPctIndex : 0;
          } else {
            $savedDistricts['selectedPrecinctIndex'] = 0;
          }
        }
        $this->set('selectedDistricts', $savedDistricts);
        return;
      }
    }
    $savedDistricts = [
      'selectedHdIndex' => 0,
      'selectedPrecinctIndex' => 0,
      'districtList' => $districtList,
      'pctList' => $pctList,
    ];
    $this->set('selectedDistricts', $savedDistricts);
  }

  /**
   * getHdOptions
   * 
   * Returns the list of house districts saved in the session.
   *
   * @return array - An associative array of house district names.
   */
  public function getHdOptions(): array
  {
    $savedDistricts = $this->get('selectedDistricts');
    return empty($savedDistricts['districtList']) ? [] : $savedDistricts['districtList'];
  }

  /**
   * saveHdIndex
   * 
   * Saves the index of the selected house district in the session.
   *
   * @param int $hdIndex
   * @return void
   */
  public function saveHdIndex(int $hdIndex): void
  {
    $districts = $this->get('selectedDistricts');
    $districts['selectedHdIndex'] = $hdIndex;
    $this->set('selectedDistricts', $districts);
  }

  /**
   * getSavedHdIndex
   * 
   * Returns the index of the selected house district saved in the session.
   * If a hd_index query parameter is present in the current request, it is
   * saved to session first, so URL-driven HD selection takes effect immediately.
   *
   * @return int
   */
  public function getSavedHdIndex(): int
  {
    $hdIndexFromQuery = $this->requestStack->getCurrentRequest()->query->get('hd_index');
    if($hdIndexFromQuery !== NULL) {
      $this->saveHdIndex((int)$hdIndexFromQuery);
    }
    $districts = $this->get('selectedDistricts');
    return empty($districts['selectedHdIndex']) ? 0 : $districts['selectedHdIndex'];
  }

  /**
   * getPrecinctList
   * 
   * Returns the list of precincts saved in the session for the selected house district.
   *
   * @return array - An associative array of precinct names for the selected house district.
   */
  public function getPrecinctList(): array
  {
    $savedDistricts = $this->get('selectedDistricts');
    return empty($savedDistricts['pctList']) ? [] : $savedDistricts['pctList'];
  }

  /**
   * getSavedPrecinctIndex
   * 
   * Returns the index of the selected precinct saved in the session.
   * If a pct_index query parameter is present in the current request, it is
   * saved to session first, so URL-driven precinct selection takes effect immediately.
   *
   * @return int
   */
  public function getSavedPrecinctIndex(): int
  {
    $request = $this->requestStack->getCurrentRequest();
    $pctIndexFromQuery = $request?->query->get('pct_index');
    if ($pctIndexFromQuery !== NULL) {
      $this->savePrecinctIndex((int)$pctIndexFromQuery);
    }
    $districts = $this->get('selectedDistricts');
    return empty($districts['selectedPrecinctIndex']) ? 0 : $districts['selectedPrecinctIndex'];
  }

  public function getSavedPct(): string
  {
    $savedDistricts = $this->get('selectedDistricts');
    if (!empty($savedDistricts['pctList'])) {
      $pctIndex = $savedDistricts['selectedPrecinctIndex'] ?? 0;
      $pct = $savedDistricts['pctList'][$pctIndex] ?? 'All';
      return ($pct === 'All') ? '' : $pct;
    }
    return '';
  }

  /**
   * savePrecinctIndex
   * 
   * Saves the index of the selected precinct in the session.
   *
   * @param int $pctIndex - The index of the selected precinct.
   * @return void
   */
  public function savePrecinctIndex(int $pctIndex): void
  {
    $districts = $this->get('selectedDistricts');
    $districts['selectedPrecinctIndex'] = $pctIndex;
    $this->set('selectedDistricts', $districts);
  }

  /**
   * getSavedHd
   * 
   * Returns the saved house district value for the current user.
   *
   * @return string - The saved house district (such as '7' or '4A'), or ''
   *   for 'All' or none saved.
   */
  public function getSavedHd(): string
  {
    $savedDistricts = $this->get('selectedDistricts');
    $hd = $savedDistricts['districtList'][$savedDistricts['selectedHdIndex'] ?? 0] ?? '';
    return ($hd !== 'All' && HouseDistrict::isKnown($hd)) ? trim((string)$hd) : '';
  }

  /**
   * isOrganizedByLd
   *
   * @return bool - TRUE when each committee is a legislative district (North
   *   Dakota), so lists are narrowed by county and precinct instead of by HD.
   */
  public function isOrganizedByLd(): bool
  {
    return $this->nlpConfigurationObj->isOrganizedByLd();
  }

  /**
   * limitHdOptions
   *
   * Returns the HD select options for a list.  A committee that is a
   * legislative district (North Dakota) is narrowed by county instead of by
   * HD, so its only HD option is 'All', which NlpSearchBar doesn't show.
   *
   * @param array $hdOptions - The HD options for a site organized by county.
   * @return array
   */
  public function limitHdOptions(array $hdOptions): array
  {
    return $this->isOrganizedByLd() ? ['All'] : $hdOptions;
  }

  /**
   * setNewCounties
   *
   * Saves the county select options and returns them with the index of the
   * selected county.  Only a state party organized by legislative district
   * (North Dakota) narrows lists by county; otherwise there are no options,
   * and getSavedCounty() returns '' (all counties).
   *
   * The selected county is kept when it is still one of the options; a
   * county_index query parameter (set by the county select) overrides it.
   *
   * The value saved under 'selectedCounties' is:
   *     'countyList' => ['All', county names...],
   *     'selectedCountyIndex' => index into countyList, 0 for all counties.
   *
   * @param array $counties - The county names in the committee.
   * @return array - [$countyOptions, $currentCountyIndex]
   */
  public function setNewCounties(array $counties): array
  {
    $counties = array_values(array_filter($counties, fn($county) => (string)$county !== ''));
    if (!$this->isOrganizedByLd() || empty($counties)) {
      $this->set('selectedCounties', []);
      return [[], 0];
    }
    $countyOptions = array_merge(['All'], $counties);
    $savedCounties = $this->get('selectedCounties');
    $savedCounty = $savedCounties['countyList'][$savedCounties['selectedCountyIndex'] ?? 0] ?? 'All';
    $countyIndex = array_search($savedCounty, $countyOptions, TRUE);
    $this->set('selectedCounties', [
      'countyList' => $countyOptions,
      'selectedCountyIndex' => ($countyIndex === FALSE) ? 0 : $countyIndex,
    ]);
    $countyIndex = $this->getSavedCountyIndex();
    // A stale index (e.g., an index from another committee's list) falls back to 'All'.
    if (!isset($countyOptions[$countyIndex])) {
      $this->saveCountyIndex(0);
      $countyIndex = 0;
    }
    return [$countyOptions, $countyIndex];
  }

  /**
   * getSavedCountyIndex
   *
   * Returns the index of the selected county saved in the session.  If a
   * county_index query parameter is present in the current request, it is
   * saved to session first.
   *
   * @return int
   */
  public function getSavedCountyIndex(): int
  {
    $countyIndexFromQuery = $this->requestStack->getCurrentRequest()?->query->get('county_index');
    if ($countyIndexFromQuery !== NULL) {
      $this->saveCountyIndex((int)$countyIndexFromQuery);
    }
    $counties = $this->get('selectedCounties');
    return empty($counties['selectedCountyIndex']) ? 0 : $counties['selectedCountyIndex'];
  }

  /**
   * saveCountyIndex
   *
   * @param int $countyIndex - The index of the selected county.
   * @return void
   */
  public function saveCountyIndex(int $countyIndex): void
  {
    $counties = $this->get('selectedCounties');
    if (empty($counties['countyList'])) {
      return;
    }
    $counties['selectedCountyIndex'] = $countyIndex;
    $this->set('selectedCounties', $counties);
  }

  /**
   * getSavedCounty
   *
   * @return string - The selected county, or '' for all counties (and on a
   *   site organized by county).
   */
  public function getSavedCounty(): string
  {
    $counties = $this->get('selectedCounties');
    if (empty($counties['countyList'])) {
      return '';
    }
    $county = $counties['countyList'][$counties['selectedCountyIndex'] ?? 0] ?? 'All';
    return ($county === 'All') ? '' : (string)$county;
  }

  /**
   * set
   * 
   * Sets a value in the session storage.
   * Known Keys:
   * - turfIndex - The index of the current turf being worked on.
   * - voterContactMethods - see setVoterContactMethod above
   * - folderId - The ID of the current folder being worked on.
   * - mapRegionId - The ID of the current map region being worked on.
   *
   * @param mixed $key - The key identifying the value to be set.
   * @param mixed $value - The value to be stored in the session.
   * @return void
   */
  public function set(mixed $key, mixed $value): void
  {
    try {
      $this->sessionDataObj->set($key, $value);
    } catch (Drupal\Core\TempStore\TempStoreException $e) {
      nlp_debug_msg('set', $e);
    }
  }

  /**
   * get
   * 
   * Gets a value from the session storage.
   * If the key does not exist, it returns NULL.
   *
   * @param mixed $key - The key identifying the value to be retrieved.
   * @return mixed - The value associated with the key, or NULL if not found.
   */
  public function get(mixed $key): mixed
  {
    return $this->sessionDataObj->get($key);
  }
}
