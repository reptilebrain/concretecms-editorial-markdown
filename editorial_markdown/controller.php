<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown;

use Concrete\Core\Application\UserInterface\Dashboard\Navigation\FullNavigationFactory;
use Concrete\Core\Application\UserInterface\Dashboard\Navigation\NavigationCache;
use Concrete\Core\Attribute\Category\CategoryService;
use Concrete\Core\Command\Task\Manager;
use Concrete\Core\Command\Task\TaskService;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Entity\Attribute\Key\PageKey;
use Concrete\Core\Entity\Attribute\Key\Settings\SelectSettings;
use Concrete\Core\Entity\Attribute\Value\Value\SelectValueOption;
use Concrete\Core\Entity\Attribute\Value\Value\SelectValueOptionList;
use Concrete\Core\Http\ServerInterface;
use Concrete\Core\Package\Package;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Single;
use Concrete\Package\EditorialMarkdown\Src\DatabaseQueueAdministration;
use Concrete\Package\EditorialMarkdown\Src\QueueAdministration;
use Concrete\Package\EditorialMarkdown\Src\QueueSchema;
use Concrete\Package\EditorialMarkdown\Src\QueueEvents;
use Concrete\Package\EditorialMarkdown\Src\ExportQueue;
use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
use Concrete\Package\EditorialMarkdown\Src\ExportMiddleware;
use Concrete\Package\EditorialMarkdown\Src\ExportTask;
use Symfony\Component\HttpFoundation\Session\Session;

defined('C5_EXECUTE') or die('Access Denied.');

final class Controller extends Package
{
    protected $pkgHandle = 'editorial_markdown';
    protected $pkgVersion = '0.5.0';
    protected $appVersionRequired = '9.5.5';
    protected $pkgAutoloaderRegistries = ['src' => '\\Concrete\\Package\\EditorialMarkdown\\Src'];

    public function getPackageName()
    {
        return t('Editorial Markdown');
    }

    public function getPackageDescription()
    {
        return t('Prepares Markdown exports from selected public article content.');
    }

    public function install()
    {
        require_once __DIR__ . '/src/QueueSchema.php';
        $this->app->make(QueueSchema::class)->install();
        $package = parent::install();
        $this->installComponents($package);
        $this->app->make(TaskService::class)->add('editorial_markdown', $package);
        return $package;
    }

    public function upgrade()
    {
        require_once __DIR__ . '/src/QueueSchema.php';
        $this->app->make(QueueSchema::class)->install();
        parent::upgrade();
        $this->installComponents($this->getPackageEntity());
    }

    private function installComponents(\Concrete\Core\Entity\Package $package): void
    {
        $path = '/dashboard/system/automation/editorial_markdown';
        $page = Page::getByPath($path);
        if ($page->isError()) {
            $page = Single::add($path, $package);
        }
        if (!$page || $page->isError() || (int) $page->getPackageID() !== (int) $package->getPackageID()) {
            throw new \RuntimeException('Cannot register the Editorial Markdown Dashboard page.');
        }
        $category = $this->app->make(CategoryService::class)->getByHandle('collection')->getController();
        $existing = $category->getAttributeKeyByHandle(ArticleSource::SELECTION_ATTRIBUTE);
        if ($existing) {
            if ($existing->getPackageHandle() === $this->pkgHandle) {
                // Keep option IDs and all page version associations intact.
                $settings = $existing->getAttributeKeySettings();
                if ($settings instanceof SelectSettings) {
                    foreach ($settings->getOptionList()->getOptions() as $option) {
                        $value = $option->getSelectAttributeOptionValue();
                        if (isset(ArticleSource::LEGACY_OPTIONS[$value])) {
                            $option->setSelectAttributeOptionValue(ArticleSource::LEGACY_OPTIONS[$value]);
                        }
                    }
                    if ($existing->getAttributeKeyName() === 'Markdown-export') {
                        $existing->setAttributeKeyName('Markdown export');
                    }
                    $this->app->make(\Doctrine\ORM\EntityManagerInterface::class)->flush();
                }
            }
            return;
        }

        $key = new PageKey();
        $key->setAttributeKeyHandle(ArticleSource::SELECTION_ATTRIBUTE);
        $key->setAttributeKeyName('Markdown export');
        $options = new SelectValueOptionList();
        foreach (ArticleSource::SELECTION_OPTIONS as $position => $label) {
            $option = new SelectValueOption();
            $option->setSelectAttributeOptionValue($label);
            $option->setIsEndUserAdded(false);
            $option->setDisplayOrder($position);
            $option->setOptionList($options);
            $options->getOptions()->add($option);
        }
        $settings = new SelectSettings();
        $settings->setOptionList($options);
        $settings->setAllowMultipleValues(false);
        $settings->setAllowOtherValues(false);
        $settings->setHideNoneOption(true);
        $settings->setDisplayOrder('display_asc');
        $category->add('select', $key, $settings, $package);
    }

    public function on_start()
    {
        $this->app->bind(QueueAdministration::class, DatabaseQueueAdministration::class);
        // CLI upgrades cannot invalidate Dashboard trees in existing browser sessions.
        $this->app->resolving(FullNavigationFactory::class, function (): void {
            $session = $this->app->make(Session::class);
            $key = 'editorial_markdown.dashboard.v1';
            if (!$session->has($key)) {
                $this->app->make(NavigationCache::class)->clear();
                $session->set($key, true);
            }
        });
        $this->app->make(Manager::class)->extend('editorial_markdown', static fn($app) => $app->make(ExportTask::class));
        if ($this->app->make('config/database')->get('editorial_markdown::pilot.enabled', false)) {
            if ($this->app->make('config/database')->get('editorial_markdown::pilot.incremental', false)) {
                QueueEvents::listen(function (string $kind, int $id): void {
                    try {
                        $site = $this->app->make('site')->getDefault();
                        ExportQueue::signal($this->app->make(Connection::class), (int) $site->getSiteID(), $kind, $id);
                    } catch (\Throwable $error) {
                        // Reconciliation can recover a missed notification without blocking an editor.
                        $this->app->make('log')->error('Editorial Markdown signal failed: ' . $error::class);
                    }
                });
            }
            $this->app->make(ServerInterface::class)->addMiddleware($this->app->make(ExportMiddleware::class), 10);
        }
    }

    public function uninstall()
    {
        $this->app->make(QueueSchema::class)->uninstall();
        parent::uninstall();

        // Concrete 9.5.5 and 9.5.7 build the namespace DELETE without executing it.
        // Match only our own settings. On fixed cores this affects zero rows.
        foreach (['pilot', 'delivery'] as $group) {
            $this->app->make(Connection::class)->delete('Config', [
                'configNamespace' => $this->getPackageHandle(),
                'configGroup' => $group,
            ]);
        }
    }
}
