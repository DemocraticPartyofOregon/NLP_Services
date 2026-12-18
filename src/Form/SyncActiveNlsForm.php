<?php

namespace Drupal\nlpservices\Form;

use Drupal;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\File\FileExists;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Exception;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\nlpservices\ApiExportJobs;
use Drupal\nlpservices\ApiSavedLists;
use Drupal\nlpservices\ApiFolders;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpEncryption;
use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\Batch\SyncActiveNlsBatch;

/**
 * @noinspection PhpUnused
 */

class SyncActiveNlsForm extends FormBase
{
  
  const string DD_FOLDER_SUFFIX = '_NLs';
  
  protected ApiExportJobs $exportJobs;
  protected ApiSavedLists $savedLists;
  protected ApiFolders $folders;
  protected NlpNls $nls;
  protected NlpEncryption $nlpEncrypt;
  protected NlpSessionData $nlpSessionObj;
  
  
  public function __construct(
    ApiExportJobs $exportJobs, 
    ApiSavedLists $savedLists, 
    ApiFolders $folders,       
    NlpNls $nls, 
    NlpEncryption $nlpEncrypt, 
    NlpSessionData $nlpSessionObj)
  {
    $this->exportJobs = $exportJobs;
    $this->savedLists = $savedLists;
    $this->folders = $folders;
    $this->nls = $nls;
    $this->nlpEncrypt = $nlpEncrypt;
    $this->nlpSessionObj = $nlpSessionObj;
  }
  
  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): SyncActiveNlsForm
  {
    return new static(
      $container->get('nlpservices.export_jobs'),
      $container->get('nlpservices.saved_lists'),
      $container->get('nlpservices.folders'),
      $container->get('nlpservices.nls'),
      $container->get('nlpservices.encryption'),
      $container->get('nlpservices.session_data'),
    );
  }
  
  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_sync_active_nls_form';
  }
  
  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    $form['#attached']['library'][] = 'nlpservices/info-boxes';
    $form['#attached']['library'][] = 'nlpservices/table-helper';
    $form['#attached']['library'][] = 'nlpservices/hint-note';
    // Core's single-submit guard: a double click on Synchronize otherwise sends
    // a second POST that hides the first one's redirect to the batch page.
    $form['#attached']['library'][] = 'core/drupal.form';

    $committee = $this->nlpSessionObj->getCommittee();
    if (empty($committee)) {
      $messenger = Drupal::messenger();
      $messenger->addWarning(t('The committee is not specified. Use the "Manage Committee" tab to select a committee.'));
      return [];
    }
    $form_state->set('committee', $committee);
    
    // Search for any folders with the committee name somewhere in the folder name.  We do this because
    // the API can see every folder, regardless of committee, and only committee-specific folders are of
    // value here.
    $database = 1;
    $folderInfo = $this->folders->getApiFolders($committee, $database);
    $folderIdFound = 0;
    $committeeFolderName = $committee . self::DD_FOLDER_SUFFIX;
    $folderId = 0;
    foreach ($folderInfo as $folderId => $folderName) {
      if ($folderName == $committeeFolderName) {
        $folderIdFound = $folderId;
        break;
      }
    }
    if (empty($folderIdFound)) {
      $form['done1'] = [
        '#markup' => '<p>The committee folder has not been set up. Please contact
the NLP Services Admin.</p>',
      ];
      return $form;
    }
    // Get a list of saved lists in the committee folder.
    $lists = $this->savedLists->getSavedLists( $committee, $database, $folderId );
    if (empty($lists)) {
      $form['no-lists'] = [
        '#markup' => '<p>There are no lists saved in the committee folder.</p>',
      ];
      return $form;
    }
    // Create a list of saved lists for the selection display.
    $options = [];
    foreach ($lists as $list) {
      $options[$list['savedListId']] = '<b>Name: </b>' . $list['name'] .
        ' <b>Description:</b> ' . $list['description'] .
        ' <b>NL Count:</b> ' . $list['listCount'];
    }
    // Keep each list's NL count so submit can tell when the export comes back short.
    $form_state->set('listCounts', array_column($lists, 'listCount', 'savedListId'));

    // No #default_value: the options are keyed by saved list ID, so a default
    // of 0 matched no list and, if the user clicked Synchronize without
    // choosing one, Drupal rejected it as "The submitted value 0 ... is not
    // allowed." With no default, #required gives a plain "field is required".
    $form['file_select'] = [
      '#title' => t('Select file with list of NLs.'),
      '#type' => 'radios',
      '#options' => $options,
      '#required' => TRUE,
    ];
    
    // Add a button to submit the form.
    $form['submit'] = [
      '#type' => 'submit',
      '#value' => 'Synchronize',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $messenger = Drupal::messenger();
    $listId = (int) $form_state->getValue('file_select');
    $committee = $form_state->get('committee');

    // Only one rebuild per committee at a time. The mark also tells a turf sync
    // in this committee that the NLs are being rebuilt.
    if (!$this->nls->startActiveNlsSync($committee)) {
      $messenger->addError(t('Someone else is already rebuilding the list of active NLs for @committee. Wait a few minutes for the rebuild to finish, then sync the active NLs again if you still need to.',
        ['@committee' => $committee]));
      return;
    }

    // Get a list of vanIds for the NLs in the list.
    $database = 1;
    $activistCodes = ['NLPNotRegisteredAC', 'NLPDropoutAC', ];
    $exportJob = $this->exportJobs->getExportJobs( $committee, $database, $listId, $activistCodes );
    if (empty($exportJob) or $exportJob['result'] != 'ok' OR empty($exportJob['downloadUrl'])) {
      $messenger->addError('NL database build failed.');
      $this->nls->endActiveNlsSync($committee);
      return;
    }
    // The old list of active NLs is deleted by the first batch step, not here,
    // so a submission that never reaches the batch page leaves it intact.
    $remoteUrl = $exportJob['downloadUrl'];

    // Create a temporary file with a unique name and copy the remote file to it.
    $temp_dir = 'public://temp';
    $createDate = date('Y-m-d-H-i-s', time());
    $localFileUrl = $temp_dir . '/nls_list_' . $createDate . '.csv';
    try {
      $file = Drupal::service('file.repository')->writeData('', $localFileUrl,
        FileExists::Replace);
    } catch (EntityStorageException $e) {
      nlp_debug_msg('File create failed.', $e);
      $this->nls->endActiveNlsSync($committee);
      return;
    }
    $file->setTemporary();
    try {
      $file->save();
    } catch (Exception $e) {
      nlp_debug_msg('error', $e);
      $this->nls->endActiveNlsSync($committee);
      return;
    }
    $copied = copy($remoteUrl, $localFileUrl);

    // Record which list was asked for, which list VoteBuilder says it
    // exported, and how many NLs came back, so a sync that processes the
    // wrong list can be traced from the log.
    $lines = $copied ? file($localFileUrl, FILE_SKIP_EMPTY_LINES) : FALSE;
    $rowCount = ($lines === FALSE) ? 'unreadable' : max(count($lines) - 1, 0);
    Drupal::logger('nlpservices')->notice(
      'Sync active NLs: committee @committee, selected listId @listId, VoteBuilder exported savedListId @exported, file @file has @rows NL rows.',
      [
        '@committee' => $committee,
        '@listId' => $listId,
        '@exported' => $exportJob['savedListId'] ?? 'none',
        '@file' => $localFileUrl,
        '@rows' => $rowCount,
      ]
    );
    $listCounts = $form_state->get('listCounts');
    $warning = $this->shortExportWarning($listCounts[$listId] ?? NULL, $rowCount);
    if ($warning !== NULL) {
      $messenger->addWarning($warning);
    }

    // Send the local file to the batch process to chunk the list into smaller
    // parts and provide a progress throbber for creating the new list of
    // active NLs.
    $args = [
      'uri'    => $localFileUrl,
      'committee' => $committee,
    ];
    $batch = [
      'title'            => t('Processing sync of active NLs.'),
      'init_message'     => t('Sync is starting.'),
      'progress_message' => t('Processed @percentage % of active NLs file.'),
      'error_message'    => t('Sync of NLs has encountered an error.'),
      'finished'         => [SyncActiveNlsBatch::class, 'finished'],
      'operations'       => [
        [[SyncActiveNlsBatch::class, 'process'], [$args]],
      ],
    ];
    batch_set($batch);
  }

  /**
   * shortExportWarning
   *
   * VoteBuilder gives no error when an export leaves people out, e.g., when a
   * child API key can't see records built under the parent key. Compare the
   * rows in the exported file to the list's NL count and say so when it's short.
   *
   * @param int|null $expected - the list's NL count, NULL if unknown.
   * @param int|string $rowCount - NL rows in the file, or 'unreadable'.
   * @return TranslatableMarkup|null - the warning, or NULL when nothing is missing.
   */
  private function shortExportWarning(?int $expected, int|string $rowCount): ?TranslatableMarkup
  {
    if ($expected === NULL || !is_int($rowCount) || $rowCount >= $expected) {
      return NULL;
    }
    return t('VoteBuilder exported @rows of the @expected NLs in this list. Some NLs may not be visible to this committee\'s API key.',
      ['@rows' => $rowCount, '@expected' => $expected]);
  }

}
