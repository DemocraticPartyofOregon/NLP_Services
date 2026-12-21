<?php

declare(strict_types=1);

namespace Drupal\Tests\nlpservices\Unit\Config;

use Drupal;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\nlpservices\Config\InstructionsConfigurationForm;
use Drupal\nlpservices\NlpConfiguration;
use Drupal\nlpservices\NlpInstructions;
use Drupal\nlpservices\NlpPaths;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Constraint\Callback;

#[CoversClass(InstructionsConfigurationForm::class)]
#[Group('nlpservices')]
class InstructionsConfigurationFormTest extends UnitTestCase {

  private NlpConfiguration $configurationMock;
  private NlpInstructions $instructionsMock;
  private NlpPaths $pathsMock;
  private FileSystemInterface $fileSystemMock;
  private MessengerInterface $messengerMock;

  /** @var string[] Absolute directories created by tests, removed in tearDown(). */
  private array $tempDirs = [];

  protected function setUp(): void {
    parent::setUp();

    if (!defined('DRUPAL_ROOT')) {
      define('DRUPAL_ROOT', sys_get_temp_dir());
    }

    $this->configurationMock = $this->createMock(NlpConfiguration::class);
    $this->instructionsMock = $this->createMock(NlpInstructions::class);
    $this->pathsMock = $this->createMock(NlpPaths::class);
    $this->fileSystemMock = $this->createMock(FileSystemInterface::class);
    $this->messengerMock = $this->createMock(MessengerInterface::class);

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('messenger', $this->messengerMock);
    Drupal::setContainer($container);
  }

  protected function tearDown(): void {
    parent::tearDown();
    Drupal::setContainer(new ContainerBuilder());
    foreach (array_reverse($this->tempDirs) as $dir) {
      foreach (glob($dir . '*') ?: [] as $file) {
        if (is_file($file)) {
          unlink($file);
        }
      }
      if (is_dir($dir)) {
        rmdir($dir);
      }
    }
    $this->tempDirs = [];
  }

  // ---------------------------------------------------------------------------
  // Helpers
  // ---------------------------------------------------------------------------

  private function buildForm(): InstructionsConfigurationForm {
    $form = new InstructionsConfigurationForm(
      $this->configurationMock,
      $this->instructionsMock,
      $this->pathsMock,
      $this->fileSystemMock,
    );
    $form->setStringTranslation($this->getStringTranslationStub());
    $form->setMessenger($this->messengerMock);
    return $form;
  }

  /**
   * Creates a real, empty directory under DRUPAL_ROOT; returns its absolute path.
   */
  private function makeDir(string $name): string {
    $absolute = DRUPAL_ROOT . '/nlp_test_' . $name . '_' . uniqid() . '/';
    mkdir($absolute, 0777, TRUE);
    $this->tempDirs[] = $absolute;
    return $absolute;
  }

  /**
   * Stubs the default docs folder (with the given files) and one
   * instructions folder per committee.
   *
   * @return array - committee => absolute instructions folder.
   */
  private function stubFolders(array $defaultFiles, array $committees): array {
    $docs = $this->makeDir('docs');
    foreach ($defaultFiles as $file) {
      file_put_contents($docs . $file, 'pdf');
    }
    $map = [['DEFAULT_DOCS', '', FALSE, substr($docs, strlen(DRUPAL_ROOT) + 1)]];
    $instDirs = [];
    foreach ($committees as $committee) {
      $instDirs[$committee] = $this->makeDir('inst');
      $map[] = ['INST', $committee, FALSE, $instDirs[$committee]];
    }
    $this->pathsMock->method('getPath')->willReturnCallback(function (string $type, string $committee = '') use ($map) {
      foreach ($map as [$t, $c, , $path]) {
        if ($t === $type && ($t === 'DEFAULT_DOCS' || $c === $committee)) {
          return $path;
        }
      }
      return '';
    });
    $this->configurationMock->method('getCommitteeNames')->willReturn($committees);
    return $instDirs;
  }

  private function emptyInstructions(): array {
    $rec = ['committee' => '', 'type' => '', 'fileName' => '', 'originalFileName' => ''];
    return ['canvass' => $rec, 'postcard' => $rec];
  }

  private function messageContaining(string $needle): Callback {
    return $this->callback(fn($markup) => str_contains($markup->getUntranslatedString(), $needle));
  }

  private function submit(): FormState {
    $formState = new FormState();
    $form = [];
    $this->buildForm()->submitForm($form, $formState);
    return $formState;
  }

  // ---------------------------------------------------------------------------
  // buildForm
  // ---------------------------------------------------------------------------

  public function testGetFormIdReturnsExpectedId(): void {
    $this->assertSame('nlpservices_instructions_configuration_form', $this->buildForm()->getFormId());
  }

  public function testBuildFormHasSubmitAndBackLink(): void {
    $form = $this->buildForm()->buildForm([], new FormState());
    $this->assertSame('submit', $form['actions']['submit']['#type']);
    $this->assertStringContainsString('/admin/config/nlp_menu/nlp_conf', $form['button_link']['#markup']);
    $this->assertArrayNotHasKey('report', $form);
  }

  // ---------------------------------------------------------------------------
  // submitForm
  // ---------------------------------------------------------------------------

  public function testSubmitWarnsWhenNoCommitteeHasAKey(): void {
    $this->configurationMock->method('getCommitteeNames')->willReturn([]);
    $this->messengerMock->expects($this->once())->method('addWarning')->with($this->messageContaining('Step 1'));
    $this->fileSystemMock->expects($this->never())->method('copy');
    $this->instructionsMock->expects($this->never())->method('createInstructions');
    $this->submit();
  }

  public function testSubmitErrorsWhenDefaultInstructionsAreMissing(): void {
    $this->stubFolders(['CuttingTurf-2026-12-20.pdf'], ['Lane']);
    $this->messengerMock->expects($this->once())->method('addError')->with($this->messageContaining('missing from the module'));
    $this->fileSystemMock->expects($this->never())->method('copy');
    $this->submit();
  }

  public function testSubmitInstallsBothTypesForACommitteeWithNone(): void {
    $instDirs = $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf', 'InstructionsPostcard-2025-06-17.pdf',
      'InstructionsCanvass-2025-06-17.docx'], ['Lane']);
    $this->instructionsMock->method('getInstructions')->with('Lane')->willReturn($this->emptyInstructions());

    $copies = [];
    $this->fileSystemMock->expects($this->exactly(2))->method('copy')
      ->willReturnCallback(function ($source, $destination) use (&$copies) {
        $copies[] = [basename($source), $destination];
        return $destination;
      });
    $records = [];
    $this->instructionsMock->expects($this->exactly(2))->method('createInstructions')
      ->willReturnCallback(function (array $req) use (&$records) {
        $records[$req['type']] = $req;
      });

    $report = $this->submit()->get('report');

    $this->assertSame(['InstructionsCanvass-2025-06-17.pdf', 'InstructionsPostcard-2025-06-17.pdf'], array_column($copies, 0));
    $this->assertStringStartsWith($instDirs['Lane'] . 'canvass_instructions_', $copies[0][1]);
    $this->assertSame('Lane', $records['canvass']['committee']);
    $this->assertSame('InstructionsCanvass-2025-06-17.pdf', $records['canvass']['originalFileName']);
    $this->assertSame(basename($copies[1][1]), $records['postcard']['fileName']);
    $this->assertCount(2, $report['installed']);
    $this->assertSame([], $report['kept']);
  }

  public function testSubmitKeepsInstructionsAlreadyUploaded(): void {
    $instDirs = $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf', 'InstructionsPostcard-2025-06-17.pdf'], ['Lane']);
    file_put_contents($instDirs['Lane'] . 'canvass_instructions_1.pdf', 'theirs');
    $current = $this->emptyInstructions();
    $current['canvass'] = ['committee' => 'Lane', 'type' => 'canvass', 'fileName' => 'canvass_instructions_1.pdf',
      'originalFileName' => 'LaneCanvass.pdf'];
    $this->instructionsMock->method('getInstructions')->willReturn($current);

    $this->fileSystemMock->expects($this->once())->method('copy')
      ->with($this->stringEndsWith('InstructionsPostcard-2025-06-17.pdf'), $this->anything());
    $this->instructionsMock->expects($this->once())->method('createInstructions')
      ->with($this->callback(fn(array $req) => $req['type'] === 'postcard'));

    $report = $this->submit()->get('report');
    $this->assertSame([['committee' => 'Lane', 'type' => 'canvass', 'file' => 'LaneCanvass.pdf']], $report['kept']);
  }

  public function testSubmitReplacesARecordWhoseFileIsGone(): void {
    $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf'], ['Lane']);
    $current = $this->emptyInstructions();
    $current['canvass']['fileName'] = 'canvass_instructions_1.pdf';
    $this->instructionsMock->method('getInstructions')->willReturn($current);

    $this->fileSystemMock->expects($this->once())->method('copy');
    $this->instructionsMock->expects($this->once())->method('createInstructions');
    $this->messengerMock->expects($this->once())->method('addWarning')->with($this->messageContaining('missing from the module'));

    $report = $this->submit()->get('report');
    $this->assertCount(1, $report['installed']);
  }

  public function testSubmitUsesTheLatestDatedDefault(): void {
    $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf', 'InstructionsCanvass-2026-12-20.pdf'], ['Lane']);
    $this->instructionsMock->method('getInstructions')->willReturn($this->emptyInstructions());
    $this->fileSystemMock->expects($this->once())->method('copy')
      ->with($this->stringEndsWith('InstructionsCanvass-2026-12-20.pdf'), $this->anything());
    $this->submit();
  }

  public function testSubmitInstallsForEveryCommittee(): void {
    $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf'], ['Lane', 'Benton', 'Linn']);
    $this->instructionsMock->method('getInstructions')->willReturn($this->emptyInstructions());
    $committees = [];
    $this->instructionsMock->expects($this->exactly(3))->method('createInstructions')
      ->willReturnCallback(function (array $req) use (&$committees) {
        $committees[] = $req['committee'];
      });
    $this->submit();
    $this->assertSame(['Lane', 'Benton', 'Linn'], $committees);
  }

  public function testSubmitReportsAFailedCopyAndRecordsNothing(): void {
    $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf'], ['Lane']);
    $this->instructionsMock->method('getInstructions')->willReturn($this->emptyInstructions());
    $this->fileSystemMock->method('copy')->willThrowException(new FileException('disk full'));
    $this->instructionsMock->expects($this->never())->method('createInstructions');
    $this->messengerMock->expects($this->once())->method('addError')->with($this->messageContaining('could not be installed'));

    $report = $this->submit()->get('report');
    $this->assertSame('disk full', $report['failed'][0]['error']);
  }

  public function testSubmitReportsAnUnreadableInstructionsTable(): void {
    $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf'], ['Lane']);
    $this->instructionsMock->method('getInstructions')->willReturn([]);
    $this->fileSystemMock->expects($this->never())->method('copy');

    $report = $this->submit()->get('report');
    $this->assertCount(1, $report['failed']);
  }

  public function testReportIsShownAfterSubmit(): void {
    $this->stubFolders(['InstructionsCanvass-2025-06-17.pdf'], ['Lane']);
    $this->instructionsMock->method('getInstructions')->willReturn($this->emptyInstructions());
    $formState = $this->submit();
    $this->assertTrue($formState->isRebuilding());
    $form = $this->buildForm()->buildForm([], $formState);
    $this->assertSame([['Lane', 'canvass', 'InstructionsCanvass-2025-06-17.pdf']], $form['report']['installed']['table']['#rows']);
  }

}
