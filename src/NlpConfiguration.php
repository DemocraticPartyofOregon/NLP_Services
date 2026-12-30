<?php

namespace Drupal\nlpservices;

use DateTime;
use Exception;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Symfony\Component\DependencyInjection\ContainerInterface;

class NlpConfiguration
{
  public const string ORGANIZED_BY_COUNTY = 'county';
  public const string ORGANIZED_BY_LD = 'ld';

  protected NlpEncryption $nlpEncrypt;
  protected ConfigFactoryInterface $config;
  protected ImmutableConfig $nlpConfig;
  protected ApiKeyManagement $apiKeyManagementObj;

  private array $canvassResponseCodes;

  public function __construct( ApiKeyManagement $apiKeyManagementObj, NlpEncryption $nlpEncrypt, ConfigFactoryInterface $config ) {
    $this->nlpEncrypt = $nlpEncrypt;
    $this->config = $config;
    $this->apiKeyManagementObj = $apiKeyManagementObj;

    $this->nlpConfig = $this->config->get('nlpservices.configuration');
    $canvassResponseCodes = $this->nlpConfig->get('nlpservices_canvass_response_codes');
    $this->canvassResponseCodes = empty($canvassResponseCodes) ? [] : $canvassResponseCodes;
  }

  public static function create(ContainerInterface $container): static
  {
    return new static(
      $container->get('nlpservices.api_key_management'),
      $container->get('nlpservices.encryption'),
      $container->get('config.factory'),
    );
  }

  /**
   * getDebug
   *
   * Get the debug status to indicate debug messages should be displayed.
   *
   * @return bool
   *   The debug status indicator.
   */
  public function getDebug(): bool
  {
    $debug = $this->nlpConfig->get('nlpservices-debug');
    return empty($debug) ? FALSE : $debug;
  }

  /**
   * setDebug
   *
   * Set the debug mode for NLP Services.  Used to insert debug messages during a live election.
   *
   * @param bool $debug
   *   TRUE to enable debug mode, FALSE to disable.
   */
  public function setDebug(bool $debug): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set('nlpservices-debug', $debug)->save();
  }

  /**
   * @param string $key
   * @param mixed $value
   * @return void
   */
  public function set( string $key, mixed $value): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set($key, $value)->save();
  }

  /**
   * getActivistCode
   *
   * Get the Activist Code associated with the given code name.
   *
   * @param string $codeName
   * @return int
   *   Returns the NLP Voter Activist Code.
   */
  public function getActivistCode(string $codeName): int
  {
    $activistCode = $this->nlpConfig->get($codeName);
    return empty($activistCode) ? 0 : $activistCode;
  }

  /**
   * setActivistCode
   *
   * @param string $codeName
   * @param int $codeValue
   * @return void
   */
  public function setActivistCode(string $codeName, int $codeValue): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set($codeName, $codeValue)->save();
  }

  /**
   * getCycle
   *
   * Get the election cycle. This text is configured in the election setup.
   *
   * @return string
   *   Returns the election cycle.
   */
  public function getCycle(): string
  {
    $electionDates = $this->nlpConfig->get('nlpservices-election-configuration');
    return empty($electionDates['nlp_election_cycle'])?'':$electionDates['nlp_election_cycle'];
  }

  /**
   * getElectionName
   *
   * Get the election name. This text is configured in the election setup.
   *
   * @return string
   *   Returns the election name.
   */
  public function getElectionName(): string
  {
    $electionDates = $this->nlpConfig->get('nlpservices-election-configuration');
    return empty($electionDates['nlp_cycle_name'])?'':$electionDates['nlp_cycle_name'];
  }

  /**
   * getElectionDate
   *
   * Get the election date. This date is configured in the election setup and is saved in
   * the form: yyyy-mm-dd.
   *
   * @param bool $formatted
   *   If TRUE, return the date formatted like "Monday 1st of January 2024".
   *
   * @return string
   *   Returns the election date.
   */
  public function getElectionDate(bool $formatted = FALSE): string
  {
    $electionDates = $this->nlpConfig->get('nlpservices-election-configuration');
    $electionDate = empty($electionDates['nlp_election_date'])?'':$electionDates['nlp_election_date'];
    if($formatted && $electionDate !== '') {
      $electionDate = date('F j, Y',strtotime($electionDate));
      try {
        $date = new DateTime($electionDate);
        $timestamp = $date->getTimestamp();
        $electionDate = date('l jS \of F Y',$timestamp);
      } catch (Exception $e) {
        nlp_debug_msg('getElectionDate', $e);
        $electionDate = '';
      }
    }
    return $electionDate;
  }

  /**
   * getBallotDropDate
   *
   * Get the ballot drop date. This date is configured in the election setup and is saved in
   * the form: yyyy-mm-dd.
   *
   * @param bool $formatted
   *   If TRUE, return the date formatted like "Monday 1st of January 2024".
   *
   * @return string
   *   Returns the ballot drop date.
   */
  public function getBallotDropDate(bool $formatted = FALSE): string
  {
    $electionDates = $this->nlpConfig->get('nlpservices-election-configuration');
    // Before 7.3 this date was saved as nlp_ballot_drop_date.
    $ballotDropDate = $electionDates['nlp_early_voting_start_date'] ?? $electionDates['nlp_ballot_drop_date'] ?? '';
    if($formatted && $ballotDropDate !== '') {
      $electionDate = date('F j, Y',strtotime($ballotDropDate));
      try {
        $date = new DateTime($electionDate);
        $timestamp = $date->getTimestamp();
        $ballotDropDate = date('l jS \of F Y',$timestamp);
      } catch (Exception $e) {
        nlp_debug_msg('getBallotDropDate', $e);
        $ballotDropDate = '';
      }
    }
    return $ballotDropDate;
  }

  /**
   * getStateName
   *
   * Get the name of the state for this instance of NLP Services. This text is
   * configured in the election setup.
   *
   * @return string
   *   Returns the state name.
   */
  public function getStateName(): string
  {
    $stateName = $this->nlpConfig->get('nlpservices-state-name');
    return $stateName ?? '';
  }

  public function setStateName(string $stateName): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set('nlpservices-state-name', $stateName)->save();
  }

  /**
   * getPartyOrganization
   *
   * How the state party is organized, which sets the order of the
   * geographic levels in the forms:
   * - ORGANIZED_BY_COUNTY (the default, as in Oregon): each VoteBuilder
   *   committee is a county, and HDs are divided into precincts.
   * - ORGANIZED_BY_LD (as in North Dakota): each committee is a legislative
   *   district, which elects one senator and two representatives.  It
   *   contains parts of counties, which are divided into precincts, so the
   *   lists are narrowed by county and precinct rather than by HD.
   *
   * @return string
   */
  public function getPartyOrganization(): string
  {
    $organization = $this->nlpConfig->get('nlpservices-party-organization');
    return ($organization === self::ORGANIZED_BY_LD) ? self::ORGANIZED_BY_LD : self::ORGANIZED_BY_COUNTY;
  }

  public function setPartyOrganization(string $organization): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set('nlpservices-party-organization', $organization)->save();
  }

  /**
   * isOrganizedByLd
   *
   * @return bool
   *   TRUE when each committee is a legislative district (North Dakota).
   */
  public function isOrganizedByLd(): bool
  {
    return $this->getPartyOrganization() === self::ORGANIZED_BY_LD;
  }

  /**
   * getVoterBuilderUpdateDate
   *
   * Get the most recent date of the VoterFile.  This date is
   * set by the NLP Admin whenever the state party updates the VoterFile for new
   * voter registrations.  It indicates that existing turfs may be out of date and
   * a resyncing is needed.
   *
   * @return string
   *   Returns the VoteBuilder update date.
   */
  public function getVoterBuilderUpdateDate(): string
  {
    return empty($this->nlpConfig->get('nlpservices-votebuilder-update-date'))?'':
        $this->nlpConfig->get('nlpservices-votebuilder-update-date');
  }

  /**
   * setVotebuilderUpdateDate
   *
   * @param string $date
   * @return void
   */
  public function setVotebuilderUpdateDate(string $date): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set('nlpservices-votebuilder-update-date', $date)->save();
  }

  /**
   * getCommitteeNames
   *
   * Get the names of the VoteBuilder committees that have an API key, other
   * than the State Committee.  In Oregon each committee is a county.  The
   * list is saved when the API keys are configured, under the
   * nlpservices-committee-names config key.
   *
   * @return array
   *   Returns an array of committee names.
   */
  public function getCommitteeNames(): array
  {
    $committees = $this->nlpConfig->get('nlpservices-committee-names');
    if (empty($committees)) {
      return [];
    }
    // V7_2_1 stored a map of 'State' => state name and county => HD list.
    // nlpservices_update_10005() converts it; until then, use the keys.
    if (!array_is_list($committees)) {
      unset($committees['State']);
      return array_map('strval', array_keys($committees));
    }
    return $committees;
  }

  /**
   * getPledgeSurveyQuestion
   *
   * Get the pledge-to-vote survey question. This is configured in the election setup.
   *
   * The survey question provides the following keys:
   * - surveyQuestionId (int) - The ID of the survey question.
   * - scriptQuestion (string) - The text of the survey question.
   * - responses (array) - An indexed array of responses to the survey question.
   *    The response array contains:
   *      The index is the surveyResponseId, and the value is an array.
   *      - surveyResponseId (int) - The ID of the response.
   *      - name (string) - The text of the response.
   *
   * @return array
   *   Returns the pledge to vote survey question.
   */
  public function getPledgeSurveyQuestion(): array
  {
    $pledgeToVote = $this->nlpConfig->get('nlpservices_pledge_to_vote');
    return empty($pledgeToVote) ? [] : $pledgeToVote;
  }

  /**
   * getNlParticipationQuestion
   *
   * Get the NL Participation survey question. This text is configured in the election setup.
   *
   * The survey question provides the following keys:
   * - surveyQuestionId (int) - The ID of the survey question.
   * - scriptQuestion (string) - The text of the survey question.
   * - responses (array) - An indexed array of responses to the survey question.
   *    The response array contains:
   *      The index is the surveyResponseId, and the value is an array.
   *      - surveyResponseId (int) - The ID of the response.
   *      - name (string) - The text of the response.
   *
   * @return array
   *   Returns the NL Participation survey question.
   */
  public function getNlParticipationQuestion(): array
  {
    $nlParticipation = $this->nlpConfig->get('nlpservices_nl_participation');
    return empty($nlParticipation) ? [] : $nlParticipation;
  }

  /**
   * getCanvassResponseCodes
   *
   * Get the canvass response codes.  These are the responses used by the canvassers
   * to record the results of their canvassing.
   *
   * @return array
   *   Returns an array of canvass response codes.
   */
  public function getCanvassResponseCodes(): array
  {
    return $this->canvassResponseCodes;
  }

  /**
   * setCanvassResponseCodes
   *
   * Set the canvass response codes.  These are the responses used by the canvassers
   * to record the results of their canvassing.
   *
   * @param array $responseCodes
   * @return void
   */
  public function setCanvassResponseCodes(array $responseCodes): void
  {
    $iConfig = $this->config->getEditable('nlpservices.configuration');
    $iConfig->set('nlpservices_canvass_response_codes', $responseCodes)->save();
    $this->canvassResponseCodes = $responseCodes;
  }

  /**
   * getResponseId
   *
   * Get the response ID for a given method and response name.
   *
   * @param string $methodName
   *   The name of the method (e.g., 'Walk').
   * @param string $responseName
   *   The name of the response (e.g., 'Left Message/Lit').
   *
   * @return int
   *   Returns the response ID, or 0 if not found.
   */
  public function getResponseId(string $methodName, string $responseName): int
  {
    return !empty($this->canvassResponseCodes[$methodName]['responses'][$responseName])
      ? $this->canvassResponseCodes[$methodName]['responses'][$responseName] : 0;
  }

  /**
   * getContactResponses
   *
   * Get the contact responses for a given method.  The method is an array with a 'name' key.
   * The responses are the responses used by the canvassers to record the results of their canvassing.
   *
   * @param array $method
   *   An array containing the 'name' of the method.
   *
   * @return array
   *   Returns an array of contact responses for the specified method.
   */
  public function getContactResponses(array $method): array {
    if (empty($this->canvassResponseCodes[$method['name']])) { return []; }
    return $this->canvassResponseCodes[$method['name']]['responses'];
  }

  /**
   * getContactResponse
   *
   * Get the contact response name for a given method and response ID.
   *
   * @param string $method
   *   The name of the method (e.g., 'Walk').
   * @param int $responseId
   *   The ID of the response.
   *
   * @return string
   *   Returns the contact response name or an empty string if not found.
   */
  public function getContactResponse(string $method, int $responseId): string {
    $responses = $this->getContactResponses(['name' => $method]);
    foreach ($responses as $responseName => $response) {
      if ($response == $responseId) {
        return $responseName;
      }
    }
    return '';
  }

  /**
   * getContactId
   *
   * Get the contact ID for a given contact method name.
   *
   * @param string $contactMethodName
   *   The name of the contact method (e.g., 'Walk').
   *
   * @return int
   *   Returns the contact ID, or 0 if not found.
   */
  public function getContactId(string $contactMethodName): int
  {
    return $this->canvassResponseCodes[$contactMethodName]['code'];
  }

  /**
   * getContactMethods
   *
   * Get the contact methods.  The contact methods are the methods used by the canvassers
   * to record the results of their canvassing.
   * The contact methods are returned as an array with the contactMethodId as the key
   * and the contactMethodName as the value.
   *
   * @return array
   *   Returns an array of contact methods with their codes.
   */
  public function getContactMethods(): array
  {
    $contactMethods = [];
    foreach ($this->canvassResponseCodes as $method => $methodData) {
      $contactMethods[$methodData['code']] = $method;
    }
    return $contactMethods;
  }

  /**
   * getContactMethod
   *
   * Get the contact method name for a given contact ID.
   *
   * @param int $contactId
   *   The ID of the contact method.
   *
   * @return string
   *   Returns the contact method name or an empty string if not found.
   */
  public function getContactMethod(int $contactId): string
  {
    $contactMethods = $this->getContactMethods();
    return !empty($contactMethods[$contactId]) ? $contactMethods[$contactId] : '';
  }

  /**
   * getAlternatePhoneReportCodes
   *
   * Get the alternate phone report codes. These are the codes used to report
   * alternate phone numbers for voters.
   *
   * @return array
   *   Returns an array of alternate phone report codes.
   */
  public function getAlternatePhoneReportCodes(): array
  {
    return $this->nlpConfig->get('nlpservices_alt_phone_response_codes');
  }

  /**
   * getCrosstabCreateTime
   *
   * Get the time the crosstab information uploaded to NLP was created. This is the time
   * when the crosstab was last created.
   *
   * @return int
   *   Returns the crosstab create time in ISO format.
   */
  public function getCrosstabCreateTime(): int
  {
    return empty($this->nlpConfig->get('nlpservices-crosstab-create-time'))?0
        :$this->nlpConfig->get('nlpservices-crosstab-create-time');
  }

  /**
   * getNotificationEmail
   *
   * Get the email address to send notifications to. This is used to send notifications
   * about important events, such as when a turf is created or updated.
   *
   * @return string
   *   Returns the notification email address.
   */
  public function getNotificationEmail(): string
  {
    $emailConfiguration = $this->nlpConfig->get('nlpservices-email-configuration');
    return $emailConfiguration['notifications']['email'] ?? '';
  }

  /**
   * getEmailConfiguration
   *
   * Get the email configuration for a given type.
   *
   * @param string $type
   *   The type of email configuration to get.
   *
   * @return array
   *   Returns the email configuration for the given type.
   */
  public function getEmailConfiguration(string $type): array
  {
    $emailConfiguration = $this->nlpConfig->get('nlpservices-email-configuration');
    return $emailConfiguration[$type];
  }

}
