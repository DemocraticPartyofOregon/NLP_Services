<?php

namespace Drupal\nlpservices;

use Drupal\Core\File\FileSystemInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Database\Connection;

/**
 * @noinspection PhpUnused
 */
class NlpExportNlsStatus
{

  protected FileSystemInterface $fileSystem;
  protected Connection $connection;
  protected NlpVoters $voters;
  protected NlpReports $reports;
  protected NlpNls $nls;
  protected NlpTurfs $turfsObj;
  protected DrupalUser $drupalUserObj;

  public function __construct( FileSystemInterface $fileSystem,Connection $connection,NlpVoters $voters,NlpReports $reports,
                               NlpNls $nls, NlpTurfs $turfsObj, DrupalUser $drupalUserObj ) {
    $this->fileSystem = $fileSystem;
    $this->connection = $connection;
    $this->voters = $voters;
    $this->reports = $reports;
    $this->nls = $nls;
    $this->turfsObj = $turfsObj;
    $this->drupalUserObj = $drupalUserObj;
  }

  public static function create(ContainerInterface $container): NlpExportNlsStatus
  {
    return new static(
      $container->get('file_system'),
      $container->get('database'),
      $container->get('nlpservices.voters'),
      $container->get('nlpservices.reports'),
      $container->get('nlpservices.nls'),
      $container->get('nlpservices.turfs'),
      $container->get('nlpservices.drupal_user'),
    );
  }

  /**
   * createNlsStatusFile
   *
   * Creates a CSV file containing the status of NLS users for a specified committee and HD. The file is stored in a
   * temporary directory and is intended for use in analyzing NLS participation and engagement.
   *
   * @param string $tempFileName The name of the temporary file to be created.
   * @param string $committee The committee for which to generate the NLS status report. Use 'all' to include all committees.
   * @param string $hd (optional) The HD for which to generate the NLS status report.  The default, '', includes all HDs.
   * @return bool TRUE if the file was created successfully, FALSE otherwise.
   */
  public function createNlsStatusFile(string $tempFileName, string $committee, string $hd=''): bool
  {
    $hdr = [
      'mcid',
      'committee',
      'hd',
      'precinct',
      'First Name',
      'Last Name',
      'email',
      'phone',
      'Signed up',
      'Last Access Date',
      'Reported',
      'Attempts',
      'P2V',
      'Voters',
      'Doors',
      'Contact',
      'Stamps',
      'Address',
      'Assigned Turf',
      'Email (formatted)'
    ];
    $hdrCsv = implode(',', $hdr) . "\n";
    $fh = fopen($tempFileName, "w");
    if (!$fh) {
      return FALSE;
    }
    fwrite($fh, $hdrCsv);

    if ($committee === 'all') {
      $committees = $this->voters->getParticipatingCommittees();
    } else {
      $committees = [$committee];
    }
    //nlp_debug_msg_safe('$committees',$committees);
    // Loading each NL's user entity is too slow and memory hungry for an all-committee export.
    $lastAccess = $this->drupalUserObj->getLastAccessByMcid();
    foreach ($committees as $committeeName) {
      $nlList = $this->nls->getCommitteeNls($committeeName,$hd);
      if (!$nlList) {
        nlp_debug_msg('$committeeName',$committeeName);
        continue;
      }
      $counts = $this->reports->getCommitteeReportCounts($committeeName);
      foreach ($nlList as $mcid => $nl) {
        $voterCount = $this->voters->getVoterCountByNl($mcid);
        if (!empty($counts[$mcid]['attempts'])) {
          $attempts = $counts[$mcid]['attempts'];
          $contacts = $counts[$mcid]['contacts'];
        } else {
          $attempts = $contacts = '';
        }
        // restore the apostrophes.
        $nickname =  html_entity_decode($nl['nickname']);
        $lastName =  html_entity_decode($nl['lastName']);
        $email = $nl['email'];
        if (empty($email)) {
          $formatted_email = '';
        } else {
          $formatted_email = $nickname . ' ' . $lastName . '<' . $email . '>';
        }

        $doors = 0;
        $currentStatus = $this->nls->getNlsStatus($mcid);
        $signupStatus = $currentStatus['asked'];
        $contactMethod = $currentStatus['contact'];

        $turfs = $this->turfsObj->getTurfsById($mcid);
        $turfNames = '';
        foreach ($turfs as $turf) {
          if(!empty($turfNames)) {
            $turfNames .= ', ';
          }
          $turfNames .= $turf['turfName'];
          // Use the door count saved from VoteBuilder at sync.  Recounting from the
          // voter addresses costs several queries per voter, too slow for an all-committee export.
          $doors += (int) $turf['doorCount'];
        }

        $stamps = ($contactMethod === 'mail') ? $doors : 0;
        $accessDate = (!empty($lastAccess[$mcid])) ? date('Y/n/j',$lastAccess[$mcid]) : 'Never';

        $nlRecord = [
          $nl['mcid'],
          $nl['committee'],
          $nl['hd'],
          $nl['precinct'],
          $nickname,
          $lastName,
          $email,
          $nl['phone'],
          $signupStatus,
          $accessDate."\t", //Stop Excel date conversion.
          $nl['resultsReported'],
          $attempts,
          $contacts,
          $voterCount,
          $doors,
          $contactMethod,
          $stamps,
          $nl['address'],
          $turfNames,
          $formatted_email,
        ];
        fputcsv($fh, $nlRecord, escape: '');
      }
    }
    fclose($fh);
    return TRUE;
  }

}
