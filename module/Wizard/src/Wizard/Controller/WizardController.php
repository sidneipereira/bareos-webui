<?php
/**
 * bareos-webui Wizard module: graphical creation of backups and clients.
 *
 * Backup flow:  form (GET)  ->  review (POST step=review)
 *               ->  apply (POST step=apply)  ->  result
 *
 * All user-facing strings are English and go through the webui translator
 * (see ../../../language/<locale>.php).
 */

namespace Wizard\Controller;

use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\Mvc\MvcEvent;
use Laminas\View\Model\ViewModel;
use Exception;

class WizardController extends AbstractActionController
{
    const NAME_RE = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,126}$/';

    protected $wizardModel = null;
    protected $translator = null;
    protected $bsock = null;

    /* ------------------------------------------------------------ backup */

    public function indexAction()
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }
        if ($alert = $this->aclAlert(array('reload'))) {
            return $alert;
        }

        $request = $this->getRequest();
        $step = $request->isPost() ? $this->params()->fromPost('step') : null;

        // Final step: write, reload and optionally run.
        if ($step === 'apply') {
            $payload = json_decode((string)$this->params()->fromPost('payload'), true);
            if (!is_array($payload) || !isset($payload['backup'])) {
                return $this->formView(array(), $this->tr('Invalid form data. Please start the wizard again.'));
            }
            $result = $this->getWizardModel()->callHelper('apply', $payload);
            if (empty($result['ok'])) {
                $preview = $this->getWizardModel()->callHelper('preview', $payload);
                return $this->reviewView($payload, $preview['preview'] ?? '', $this->helperError($result));
            }
            $view = array('result' => $result, 'job' => $payload['backup']['name']);
            $this->withDirector(function ($bsock) use (&$view, $payload) {
                $view['reload'] = $this->getWizardModel()->reload($bsock);
                if (!empty($payload['backup']['run_now'])) {
                    $view['run'] = $this->getWizardModel()->runFull($bsock, $payload['backup']['name']);
                }
            }, $view);
            $vm = new ViewModel($view);
            $vm->setTemplate('wizard/wizard/done');
            return $vm;
        }

        // Review: render the configuration without writing it.
        if ($step === 'review') {
            $post = $this->params()->fromPost();
            $payload = array('backup' => $this->backupFromPost($post));
            $lists = $this->loadLists();
            $dup = $this->findDuplicates($payload['backup'], $lists);
            if ($dup) {
                return $this->formView($post, $dup, $lists);
            }
            $result = $this->getWizardModel()->callHelper('preview', $payload);
            if (empty($result['ok'])) {
                return $this->formView($post, $this->helperError($result), $lists);
            }
            return $this->reviewView($payload, $result['preview']);
        }

        return $this->formView(array());
    }

    /* ------------------------------------------------------------ client */

    public function clientAction()
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }
        if ($alert = $this->aclAlert(array('reload'))) {
            return $alert;
        }

        $view = array('post' => array(), 'error' => null, 'created' => null, 'status' => null);
        $request = $this->getRequest();

        if ($request->isPost() && $this->params()->fromPost('test')) {
            $name = (string)$this->params()->fromPost('test');
            if (preg_match(self::NAME_RE, $name)) {
                $this->withDirector(function ($bsock) use (&$view, $name) {
                    $view['status'] = array('client' => $name, 'output' => $this->getWizardModel()->statusClient($bsock, $name));
                }, $view);
            }
        } elseif ($request->isPost()) {
            $post = $this->params()->fromPost();
            $view['post'] = $post;
            $client = array(
                'name' => trim((string)($post['name'] ?? '')),
                'address' => trim((string)($post['address'] ?? '')),
                'port' => (int)($post['port'] ?? 9102),
                'password' => (string)($post['password'] ?? ''),
                'description' => (string)($post['description'] ?? ''),
            );
            $result = $this->getWizardModel()->callHelper('apply', array('client' => $client));
            if (empty($result['ok'])) {
                $view['error'] = $this->helperError($result);
            } else {
                $view['created'] = $result + array('name' => $client['name']);
                $view['post'] = array();
                $this->withDirector(function ($bsock) use (&$view) {
                    $view['created']['reload'] = $this->getWizardModel()->reload($bsock);
                }, $view);
            }
        }

        $view['clients'] = $this->loadLists()['clients'];
        return new ViewModel($view);
    }

    /* ------------------------------------------------------------ delete */

    /**
     * Delete a backup job. Two modes:
     *   config : removes only the job configuration (and, optionally, its
     *            FileSet/Schedule when nothing else uses them). Backups already
     *            made stay in the catalog and can still be restored.
     *   data   : also deletes the job runs from the catalog and the volumes
     *            used only by this job (their files are removed from disk).
     *            Volumes shared with other jobs are kept; only this job's
     *            records are deleted from them.
     * Director commands run with the logged-in user's ACL; "data" needs the
     * delete, purge and truncate commands.
     */
    public function deleteAction()
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }
        // Deleting (even only the configuration) is the "delete" user level.
        if ($alert = $this->aclAlert(array('reload', 'delete'))) {
            return $alert;
        }

        $jobs = array();
        $view = array();
        $this->withDirector(function ($bsock) use (&$jobs) {
            $jobs = $this->getWizardModel()->getBackupJobs($bsock);
        }, $view);
        $view += array('jobs' => $jobs, 'job' => null, 'error' => null);

        $request = $this->getRequest();
        $job = (string)($request->isPost() ? $this->params()->fromPost('job') : $this->params()->fromQuery('job'));
        if ($job === '') {
            return $this->deleteView($view);
        }
        if (!in_array($job, $jobs, true)) {
            $view['error'] = sprintf($this->tr('Backup job "%s" not found.'), $job);
            return $this->deleteView($view);
        }
        $view['job'] = $job;

        // Configuration side (helper, read-only) and catalog side (Director).
        $cfg = $this->getWizardModel()->callHelper('delete_plan', array('job' => $job));
        $view['config'] = empty($cfg['ok']) ? null : $cfg['plan'];
        $view['config_error'] = empty($cfg['ok']) ? $this->helperError($cfg) : null;
        $this->withDirector(function ($bsock) use (&$view, $job) {
            $view['plan'] = $this->getWizardModel()->getDeletePlan($bsock, $job);
        }, $view);
        $missing = $this->CommandACLPlugin()->getInvalidCommands(array('delete', 'purge', 'truncate'));
        $view['data_acl_missing'] = $missing ? implode(', ', $missing) : null;

        if (!$request->isPost() || $this->params()->fromPost('step') !== 'apply') {
            return $this->deleteView($view);
        }

        // ------------------------------------------------------------ apply
        $mode = $this->params()->fromPost('mode') === 'data' ? 'data' : 'config';
        $view['post'] = $this->params()->fromPost();
        if ((string)$this->params()->fromPost('confirm') !== $job) {
            $view['error'] = $this->tr('Type the job name exactly to confirm.');
            return $this->deleteView($view);
        }
        if (!$view['config']) {
            $view['error'] = $view['config_error'];
            return $this->deleteView($view);
        }
        if (empty($view['plan'])) {
            $view['error'] = $view['director_error'] ?? $this->tr('Could not read the job history from the Director.');
            return $this->deleteView($view);
        }
        if ($view['plan']['running']) {
            $view['error'] = sprintf($this->tr('Jobs are still running or waiting (JobId %s). Try again when they finish.'), implode(', ', $view['plan']['running']));
            return $this->deleteView($view);
        }
        if ($mode === 'data' && $view['data_acl_missing']) {
            $view['error'] = sprintf($this->tr('Your user is not allowed to run: %s. Only the job configuration can be deleted.'), $view['data_acl_missing']);
            return $this->deleteView($view);
        }

        $log = array();
        $files = array();
        $plan = $view['plan'];
        $model = $this->getWizardModel();
        $done = array('result_mode' => $mode, 'job' => $job, 'log' => &$log, 'volume_files' => array(), 'config_files' => array());

        if ($mode === 'data') {
            $exclusive = array();
            $this->withDirector(function ($bsock) use ($model, $plan, $job, &$log, &$exclusive) {
                foreach ($plan['volumes'] as $v) {
                    if (!$v['exclusive']) {
                        continue;
                    }
                    $storage = preg_match(self::NAME_RE, $v['storage']) ? ' storage=' . $v['storage'] : '';
                    foreach (array(
                        'purge volume=' . $v['name'] . ' yes',
                        'truncate volstatus=Purged volume=' . $v['name'] . $storage . ' yes',
                        'delete volume=' . $v['name'] . ' yes',
                    ) as $cmd) {
                        $log[] = array('cmd' => $cmd, 'out' => $model->command($bsock, $cmd));
                    }
                    $exclusive[] = $v['name'];
                }
                // Runs left in the catalog (shared volumes, failed runs without media).
                $left = array();
                foreach ($model->getDeletePlan($bsock, $job)['jobs'] as $j) {
                    $left[] = (int)$j['jobid'];
                }
                if ($left) {
                    $cmd = 'delete jobid=' . implode(',', $left) . ' yes';
                    $log[] = array('cmd' => $cmd, 'out' => $model->command($bsock, $cmd));
                }
            }, $done);
            if ($exclusive) {
                $res = $model->callHelper('delete_volume_files', array('volumes' => $exclusive));
                if (empty($res['ok'])) {
                    $done['volume_error'] = $this->helperError($res);
                } else {
                    $done['volume_files'] = $res['volumes'];
                }
            }
        }

        // A pool used only by this job (own volumes) is removed together with
        // the data; with "only the job" it stays, since it still holds the
        // backups already made.
        $pool = $view['config']['pool'] ?? null;
        $removePool = $mode === 'data' && $pool && $pool['removable'];
        $res = $model->callHelper('delete_config', array(
            'job' => $job,
            'remove_fileset' => (bool)$this->params()->fromPost('remove_fileset'),
            'remove_schedule' => (bool)$this->params()->fromPost('remove_schedule'),
            'remove_pool' => $removePool,
        ));
        if (empty($res['ok'])) {
            $done['config_error'] = $this->helperError($res);
        } else {
            $done['config_files'] = $res['files'];
            $this->withDirector(function ($bsock) use ($model, &$done) {
                $done['reload'] = $model->reload($bsock);
            }, $done);
            if ($removePool && in_array($pool['file'], $res['files'], true)) {
                $rec = $model->callHelper('delete_pool_record', array('pool' => $pool['name']));
                $done['pool_record'] = array('name' => $pool['name'], 'status' => empty($rec['ok']) ? $this->helperError($rec) : $rec['pool']);
            }
        }

        $vm = new ViewModel($done);
        $vm->setTemplate('wizard/wizard/delete-done');
        return $vm;
    }

    /* ---------------------------------------------------------- storages */

    /**
     * Backup locations (Storage Daemon file devices + Director storages).
     * Everybody can see them; creating and removing needs the "delete" level,
     * because it restarts the Storage Daemon.
     */
    public function storageAction()
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }
        $model = $this->getWizardModel();
        $view = array('error' => null, 'message' => null, 'post' => array(), 'restart' => null);
        $missing = $this->CommandACLPlugin()->getInvalidCommands(array('reload', 'delete', 'purge'));
        $view['can_manage'] = !$missing;
        $request = $this->getRequest();

        if ($request->isPost()) {
            $post = $this->params()->fromPost();
            $action = (string)($post['action'] ?? '');
            $name = trim((string)($post['name'] ?? ''));
            if ($action === 'create') {
                $view['post'] = $post;
            }
            $active = array();
            $this->withDirector(function ($bsock) use ($model, &$active) {
                $active = $model->getActiveJobs($bsock);
            }, $view);

            if (!$view['can_manage']) {
                $view['error'] = sprintf($this->tr('Your user is not allowed to run: %s.'), implode(', ', $missing));
            } elseif ($active) {
                $view['error'] = sprintf($this->tr('Jobs are still running or waiting (JobId %s). The Storage Daemon must be restarted to apply this change; try again when they finish.'), implode(', ', $active));
            } elseif (!empty($view['director_error'])) {
                $view['error'] = $view['director_error'];
            } elseif (in_array($action, array('create', 'delete'), true)) {
                $payload = $action === 'create'
                    ? array('name' => $name, 'path' => (string)($post['path'] ?? ''), 'create_dir' => !empty($post['create_dir']),
                            'description' => (string)($post['description'] ?? ''))
                    : array('name' => $name);
                $res = $model->callHelper('storage_' . $action, $payload);
                if (empty($res['ok'])) {
                    $view['error'] = $this->helperError($res);
                } else {
                    $this->withDirector(function ($bsock) use ($model, &$view) {
                        $view['reload'] = $model->reload($bsock);
                    }, $view);
                    $view['restart'] = $model->restartStorageDaemon();
                    if ($action === 'create') {
                        $view['message'] = sprintf($this->tr('Location %s created in %s.'), $name, rtrim((string)$post['path'], '/'));
                        $view['post'] = array();
                    } else {
                        $view['message'] = sprintf($this->tr('Location %s removed. The files in %s were kept.'), $name, $res['path']);
                    }
                    if (!$view['restart']['ok']) {
                        $view['error'] = $this->tr('The configuration was saved, but restarting the Storage Daemon failed. Restart it on the server: systemctl restart bareos-storage') . "\n\n" . $view['restart']['output'];
                    }
                }
            }
        }

        $res = $model->callHelper('storage_list', array());
        $view['storages'] = empty($res['ok']) ? array() : $res['storages'];
        if (empty($res['ok'])) {
            $view['error'] = $this->helperError($res);
        }
        $view['stats'] = array();
        $this->withDirector(function ($bsock) use ($model, &$view) {
            $view['stats'] = $model->getVolumeStats($bsock);
        }, $view);
        return new ViewModel($view);
    }

    /* ------------------------------------------------------------- users */

    /**
     * Webui users (Director consoles) with three levels:
     *   view   (webui-readonly), create (webui-admin),
     *   delete (webui-admin-wizard: also deletes backups and manages users).
     * Only users of the "delete" level can open this page.
     */
    public function usersAction()
    {
        if ($redirect = $this->requireLogin()) {
            return $redirect;
        }
        if ($alert = $this->aclAlert(array('reload', 'delete', 'purge'))) {
            return $alert;
        }

        $me = $_SESSION['bareos']['username'] ?? '';
        $view = array('me' => $me, 'error' => null, 'message' => null, 'post' => array());
        $request = $this->getRequest();
        $model = $this->getWizardModel();

        if ($request->isPost()) {
            $post = $this->params()->fromPost();
            $action = (string)($post['action'] ?? '');
            $name = trim((string)($post['name'] ?? ''));
            $payload = null;
            $password = (string)($post['password'] ?? '');

            if ($action === 'create') {
                $view['post'] = $post;
                if ($password !== (string)($post['password2'] ?? '')) {
                    $view['error'] = $this->tr('The passwords do not match.');
                } else {
                    $payload = array('mode' => 'user_create', 'name' => $name, 'level' => (string)($post['level'] ?? ''),
                                     'password' => $password, 'description' => (string)($post['description'] ?? ''));
                    $msg = $this->tr('User %s created. They can log in to the webui now.');
                }
            } elseif ($action === 'level') {
                if ($name === $me) {
                    $view['error'] = $this->tr('You cannot change the level of the user you are logged in with.');
                } else {
                    $payload = array('mode' => 'user_update', 'name' => $name, 'level' => (string)($post['level'] ?? ''));
                    $msg = $this->tr('Level of user %s changed.');
                }
            } elseif ($action === 'password') {
                if ($password !== (string)($post['password2'] ?? '')) {
                    $view['error'] = $this->tr('The passwords do not match.');
                } else {
                    $payload = array('mode' => 'user_update', 'name' => $name, 'password' => $password);
                    $msg = $this->tr('Password of user %s changed.');
                }
            } elseif ($action === 'delete') {
                if ($name === $me) {
                    $view['error'] = $this->tr('You cannot delete the user you are logged in with.');
                } else {
                    $payload = array('mode' => 'user_delete', 'name' => $name);
                    $msg = $this->tr('User %s deleted.');
                }
            }

            if ($payload) {
                $mode = $payload['mode'];
                unset($payload['mode']);
                $res = $model->callHelper($mode, $payload);
                if (empty($res['ok'])) {
                    $view['error'] = $this->helperError($res);
                } else {
                    $view['post'] = array();
                    $view['message'] = sprintf($msg, $name);
                    $this->withDirector(function ($bsock) use ($model, &$view) {
                        $view['reload'] = $model->reload($bsock);
                    }, $view);
                }
            }
        }

        $res = $model->callHelper('users_list', array());
        $view['users'] = empty($res['ok']) ? array() : $res['users'];
        if (empty($res['ok'])) {
            $view['error'] = $this->helperError($res);
        }
        return new ViewModel($view);
    }

    private function deleteView(array $view)
    {
        $vm = new ViewModel($view + array('post' => array(), 'plan' => null, 'config' => null, 'config_error' => null, 'data_acl_missing' => null));
        $vm->setTemplate('wizard/wizard/delete');
        return $vm;
    }

    /* ----------------------------------------------------------- helpers */

    private function tr($message)
    {
        if (!$this->translator) {
            $this->translator = $this->getServiceLocator()->get('MvcTranslator');
        }
        return $this->translator->translate($message, 'wizard');
    }

    /**
     * Translates a helper error: the helper returns an English format string
     * plus arguments; arguments listed in error_label_args are labels and are
     * translated too. Anything else (names, paths, bareos-dir output) is kept.
     */
    private function helperError(array $result)
    {
        if (!isset($result['error_fmt'])) {
            return $this->tr($result['error'] ?? 'Unknown error.');
        }
        $args = isset($result['error_args']) && is_array($result['error_args']) ? $result['error_args'] : array();
        foreach ((array)($result['error_label_args'] ?? array()) as $i) {
            if (isset($args[$i])) {
                $args[$i] = $this->tr($args[$i]);
            }
        }
        $message = @vsprintf($this->tr($result['error_fmt']), $args);
        return $message === false ? $result['error'] : $message;
    }

    private function backupFromPost(array $p)
    {
        $b = array(
            'name' => trim((string)($p['name'] ?? '')),
            'client' => (string)($p['client'] ?? ''),
            'description' => (string)($p['description'] ?? ''),
            'jobdefs' => (string)($p['jobdefs'] ?? ''),
            'storage' => (string)($p['storage'] ?? ''),
            'pool' => (string)($p['pool'] ?? ''),
            'messages' => (string)($p['messages'] ?? ''),
            'level' => (string)($p['level'] ?? 'Incremental'),
            'priority' => (int)($p['priority'] ?? 10),
            'run_now' => !empty($p['run_now']),
        );
        if (!empty($p['own_pool'])) {
            $b['own_pool'] = array('retention_days' => (int)($p['own_pool_days'] ?? 30));
            $b['pool'] = '';
        }
        $fsMode = $p['fs_mode'] ?? 'new';
        if ($fsMode === 'database') {
            // The helper builds the FileSet (only the dump directory) and the RunScripts.
            $b['new_fileset'] = array('name' => trim((string)($p['db_fs_name'] ?? '')));
            $b['database'] = array(
                'engine' => (string)($p['db_engine'] ?? 'mysql'),
                'databases' => (string)($p['db_names'] ?? ''),
                'dump_dir' => (string)($p['db_dir'] ?? ''),
                'defaults_file' => (string)($p['db_defaults'] ?? ''),
                'os_user' => (string)($p['db_user'] ?? ''),
                'port' => (string)($p['db_port'] ?? ''),
                'cleanup' => !empty($p['db_cleanup']),
            );
        } elseif ($fsMode === 'new') {
            $b['new_fileset'] = array(
                'name' => trim((string)($p['fs_name'] ?? '')),
                'include' => (string)($p['fs_include'] ?? ''),
                'exclude' => (string)($p['fs_exclude'] ?? ''),
                'compression' => (string)($p['fs_compression'] ?? 'LZ4'),
                'signature' => (string)($p['fs_signature'] ?? 'MD5'),
                'windows' => !empty($p['fs_windows']),
                'one_fs' => !empty($p['fs_onefs']),
            );
        } else {
            $b['fileset'] = (string)($p['fileset'] ?? '');
        }
        $mode = $p['sc_mode'] ?? 'new';
        if ($mode === 'new') {
            $b['new_schedule'] = array(
                'name' => trim((string)($p['sc_name'] ?? '')),
                'preset' => (string)($p['sc_preset'] ?? 'weekly'),
                'time' => (string)($p['sc_time'] ?? '23:00'),
                'runs' => (string)($p['sc_runs'] ?? ''),
            );
        } elseif ($mode === 'existing') {
            $b['schedule'] = (string)($p['schedule'] ?? '');
        }
        return $b;
    }

    private function findDuplicates(array $b, array $lists)
    {
        if ($b['name'] !== '' && in_array($b['name'], $lists['jobs'], true)) {
            return sprintf($this->tr('A job named "%s" already exists.'), $b['name']);
        }
        if (!empty($b['new_fileset']['name']) && in_array($b['new_fileset']['name'], $lists['filesets'], true)) {
            return sprintf($this->tr('A FileSet named "%s" already exists. Choose another name or use the existing one.'), $b['new_fileset']['name']);
        }
        if (!empty($b['new_schedule']['name']) && in_array($b['new_schedule']['name'], $lists['schedules'], true)) {
            return sprintf($this->tr('A schedule named "%s" already exists. Choose another name or use the existing one.'), $b['new_schedule']['name']);
        }
        if (!empty($b['own_pool']) && in_array($b['name'] . '-pool', $lists['pools'], true)) {
            return sprintf($this->tr('A pool named "%s" already exists. Choose another job name or a shared pool.'), $b['name'] . '-pool');
        }
        return null;
    }

    private function formView(array $post, $error = null, $lists = null)
    {
        // Show where each Storage writes ("File — /backup/bareos").
        $paths = array();
        $res = $this->getWizardModel()->callHelper('storage_list', array());
        foreach (empty($res['ok']) ? array() : $res['storages'] as $s) {
            if (!empty($s['path'])) {
                $paths[$s['name']] = $s['name'] . ' — ' . $s['path'];
            }
        }
        $vm = new ViewModel(array(
            'lists' => $lists ?: $this->loadLists(),
            'storage_labels' => $paths,
            'post' => $post,
            'error' => $error,
        ));
        $vm->setTemplate('wizard/wizard/index');
        return $vm;
    }

    private function reviewView(array $payload, $preview, $error = null)
    {
        $vm = new ViewModel(array(
            'payload' => json_encode($payload),
            'backup' => $payload['backup'],
            'preview' => $preview,
            'error' => $error,
        ));
        $vm->setTemplate('wizard/wizard/review');
        return $vm;
    }

    private function loadLists()
    {
        $lists = array_fill_keys(array('clients', 'filesets', 'schedules', 'pools', 'storages', 'messages', 'jobdefs', 'jobs'), array());
        $dummy = array();
        $this->withDirector(function ($bsock) use (&$lists) {
            $lists = $this->getWizardModel()->getResourceLists($bsock);
        }, $dummy);
        return $lists;
    }

    /**
     * Runs $fn with the session's Director connection. The 'director' service
     * is shared within the request, so the connection is opened once and only
     * closed at the end (onDispatch). Errors go to $view['director_error'].
     */
    private function withDirector(callable $fn, array &$view)
    {
        try {
            if (!$this->bsock) {
                $this->bsock = $this->getServiceLocator()->get('director');
            }
            $fn($this->bsock);
        } catch (Exception $e) {
            error_log('Wizard: ' . $e->getMessage());
            $view['director_error'] = $this->tr('Error communicating with the Director:') . ' ' . $e->getMessage();
        }
    }

    public function onDispatch(MvcEvent $e)
    {
        try {
            return parent::onDispatch($e);
        } finally {
            if ($this->bsock) {
                try {
                    $this->bsock->disconnect();
                } catch (Exception $ex) {
                    error_log($ex->getMessage());
                }
                $this->bsock = null;
            }
        }
    }

    private function requireLogin()
    {
        $this->RequestURIPlugin()->setRequestURI();
        if (!$this->SessionTimeoutPlugin()->isValid()) {
            return $this->redirect()->toRoute(
                'auth',
                array('action' => 'login'),
                array('query' => array(
                    'req' => $this->RequestURIPlugin()->getRequestURI(),
                    'dird' => $_SESSION['bareos']['director'],
                ))
            );
        }
        return null;
    }

    private function aclAlert(array $commands)
    {
        $invalid = $this->CommandACLPlugin()->getInvalidCommands($commands);
        if ($invalid) {
            $vm = new ViewModel(array('acl_alert' => true, 'invalid_commands' => implode(',', $invalid)));
            $vm->setTemplate('wizard/wizard/acl');
            return $vm;
        }
        return null;
    }

    private function getWizardModel()
    {
        if (!$this->wizardModel) {
            $this->wizardModel = $this->getServiceLocator()->get('Wizard\Model\WizardModel');
        }
        return $this->wizardModel;
    }
}
