<?php

namespace Drupal\nlpservices\Config;

use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\nlpservices\NlpConfiguration;
use Drupal\nlpservices\NlpInstructions;
use Drupal\nlpservices\NlpPaths;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Installs the default NL instructions for every committee with an API key.
 *
 * A coordinator can't send a turf until the committee has canvass or postcard
 * instructions.  This copies the module's default PDFs (docs/InstructionsCanvass-*.pdf
 * and docs/InstructionsPostcard-*.pdf) to each committee that doesn't have
 * them yet, as if the coordinator had uploaded them.  Instructions a committee
 * already uploaded are left alone.
 *
 * @noinspection PhpUnused
 */
class InstructionsConfigurationForm extends FormBase {

  // Instruction type => start of the default file's name in the module's docs folder.
  const array DEFAULT_INSTRUCTIONS = [
    'canvass' => 'InstructionsCanvass',
    'postcard' => 'InstructionsPostcard',
  ];

  protected NlpConfiguration $nlpConfigurationObj;
  protected NlpInstructions $instructionsObj;
  protected NlpPaths $pathsObj;
  protected FileSystemInterface $fileSystem;

  public function __construct(NlpConfiguration $nlpConfigurationObj, NlpInstructions $instructionsObj,
                              NlpPaths $pathsObj, FileSystemInterface $fileSystem) {
    $this->nlpConfigurationObj = $nlpConfigurationObj;
    $this->instructionsObj = $instructionsObj;
    $this->pathsObj = $pathsObj;
    $this->fileSystem = $fileSystem;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static
  {
    return new static(
      $container->get('nlpservices.configuration'),
      $container->get('nlpservices.instructions'),
      $container->get('nlpservices.paths'),
      $container->get('file_system'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_instructions_configuration_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    $form['description'] = [
      '#markup' => '<p>' . $this->t('Install the default canvass and postcard instructions for every committee
 with an API key (Step 1).  A committee that already has instructions keeps them.  A coordinator can still
 replace them with "Upload the PDF of the instructions for NLs" on the Manage Committee page.') . '</p>',
    ];
    $form['button_link'] = [
      '#markup' => '<a href="/admin/config/nlp_menu/nlp_conf" class="button">Go back</a>',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Install the default instructions'),
      '#button_type' => 'primary',
    ];
    $report = $form_state->get('report');
    if (!empty($report)) {
      $form['report'] = $this->reportDisplay($report);
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $form_state->setRebuild();
    $committees = $this->nlpConfigurationObj->getCommitteeNames();
    if (empty($committees)) {
      $this->messenger()->addWarning($this->t('No committee has an API key yet.  Do Step 1 first.'));
      return;
    }
    $sources = $this->findDefaultInstructions();
    if (empty($sources)) {
      $this->messenger()->addError($this->t('The default instructions are missing from the module.'));
      return;
    }
    foreach (array_diff_key(self::DEFAULT_INSTRUCTIONS, $sources) as $prefix) {
      $this->messenger()->addWarning($this->t('The default @prefix file is missing from the module.', ['@prefix' => $prefix]));
    }
    $report = $this->installDefaultInstructions($committees, $sources);
    $form_state->set('report', $report);
    $this->messenger()->addStatus($this->t('Installed @installed instruction file(s); @kept were already there.', [
      '@installed' => count($report['installed']),
      '@kept' => count($report['kept']),
    ]));
    if (!empty($report['failed'])) {
      $this->messenger()->addError($this->t('@count instruction file(s) could not be installed.', ['@count' => count($report['failed'])]));
    }
  }

  /**
   * findDefaultInstructions
   *
   * Finds the module's default instruction PDFs.  When there are several
   * dated versions of one, the latest by name is used.
   *
   * @return array - instruction type => absolute path of its PDF.
   */
  protected function findDefaultInstructions(): array
  {
    $sourceDir = DRUPAL_ROOT . '/' . $this->pathsObj->getPath('DEFAULT_DOCS');
    $files = @scandir($sourceDir);
    if ($files === FALSE) {
      return [];
    }
    sort($files);
    $sources = [];
    foreach ($files as $file) {
      $pathParts = pathinfo($file);
      if (strtolower($pathParts['extension'] ?? '') !== 'pdf' || !is_file($sourceDir . $file)) {
        continue;
      }
      foreach (self::DEFAULT_INSTRUCTIONS as $type => $prefix) {
        if (str_starts_with($pathParts['filename'], $prefix)) {
          $sources[$type] = $sourceDir . $file;
        }
      }
    }
    return $sources;
  }

  /**
   * installDefaultInstructions
   *
   * For each committee and type, copies the default PDF to the committee's
   * instructions folder and records it, unless the committee already has
   * instructions of that type.  A record whose file is gone counts as not
   * uploaded, since the turf email couldn't attach it.
   *
   * @param array $committees - committee names.
   * @param array $sources - instruction type => absolute path of the default PDF.
   * @return array - 'installed', 'kept' and 'failed' lists of rows with
   *   committee, type, and file (or error).
   */
  protected function installDefaultInstructions(array $committees, array $sources): array
  {
    $report = ['installed' => [], 'kept' => [], 'failed' => []];
    foreach ($committees as $committee) {
      $current = $this->instructionsObj->getInstructions($committee);
      if (empty($current)) {
        $report['failed'][] = ['committee' => $committee, 'type' => '', 'error' => (string) $this->t('The instructions table could not be read.')];
        continue;
      }
      $path = $this->pathsObj->getPath('INST', $committee);
      foreach ($sources as $type => $source) {
        $currentFile = $current[$type]['fileName'] ?? '';
        if ($currentFile !== '' && file_exists($path . $currentFile)) {
          $report['kept'][] = ['committee' => $committee, 'type' => $type, 'file' => $current[$type]['originalFileName'] ?: $currentFile];
          continue;
        }
        // The same kind of name UploadInstructionsForm gives an uploaded file.
        $fileName = $type . '_instructions_' . time() . '.pdf';
        try {
          $this->fileSystem->prepareDirectory($path, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
          $this->fileSystem->copy($source, $path . $fileName, FileExists::Replace);
        }
        catch (FileException $e) {
          $report['failed'][] = ['committee' => $committee, 'type' => $type, 'error' => $e->getMessage()];
          continue;
        }
        $this->instructionsObj->createInstructions([
          'committee' => $committee,
          'type' => $type,
          'fileName' => $fileName,
          'originalFileName' => basename($source),
        ]);
        $report['installed'][] = ['committee' => $committee, 'type' => $type, 'file' => basename($source)];
      }
    }
    return $report;
  }

  /**
   * reportDisplay
   *
   * @param array $report - from installDefaultInstructions().
   * @return array - render array.
   */
  protected function reportDisplay(array $report): array
  {
    $display = [];
    $sections = [
      'installed' => $this->t('Installed (@count)', ['@count' => count($report['installed'])]),
      'kept' => $this->t('Already there, left alone (@count)', ['@count' => count($report['kept'])]),
      'failed' => $this->t('Could not be installed (@count)', ['@count' => count($report['failed'])]),
    ];
    foreach ($sections as $key => $title) {
      if (empty($report[$key])) {
        continue;
      }
      $rows = [];
      foreach ($report[$key] as $row) {
        $rows[] = [$row['committee'], $row['type'], $row['file'] ?? $row['error'] ?? ''];
      }
      $display[$key] = [
        '#type' => 'details',
        '#title' => $title,
        '#open' => $key !== 'kept',
        'table' => [
          '#type' => 'table',
          '#header' => [$this->t('Committee'), $this->t('Type'), $key === 'failed' ? $this->t('Error') : $this->t('File')],
          '#rows' => $rows,
        ],
      ];
    }
    return $display;
  }

}
