<?php
/**
 * Access to the Director (through the webui session connection) and to the
 * privileged helper that writes the configuration.
 */

namespace Wizard\Model;

use Laminas\Json\Json;

class WizardModel
{
    const HELPER = '/usr/local/sbin/bareos-webui-confwriter';

    /**
     * Resource names offered by the wizard drop-downs.
     */
    public function getResourceLists(&$bsock)
    {
        $commands = array(
            'clients'      => '.clients',
            'filesets'     => '.filesets',
            'schedules'    => '.schedule',
            'pools'        => '.pools',
            'storages'     => '.storage',
            'messages'     => '.msgs',
            'jobdefs'      => '.jobdefs',
            'jobs'         => '.jobs',
        );
        $lists = array();
        foreach ($commands as $key => $cmd) {
            try {
                $lists[$key] = $this->extractNames($bsock->send_command($cmd, 2));
            } catch (\Exception $e) {
                error_log("Wizard: '$cmd' failed: " . $e->getMessage());
                $lists[$key] = array();
            }
        }
        return $lists;
    }

    private function extractNames($raw)
    {
        $data = Json::decode($raw, Json::TYPE_ARRAY);
        $result = isset($data['result']) && is_array($data['result']) ? $data['result'] : array();
        foreach ($result as $value) {
            if (!is_array($value)) {
                continue;
            }
            $names = array();
            foreach ($value as $k => $item) {
                if (is_array($item) && isset($item['name'])) {
                    $names[] = $item['name'];
                } elseif (is_string($item)) {
                    $names[] = $item;
                } elseif (is_string($k)) {
                    $names[] = $k;
                }
            }
            $names = array_values(array_unique($names));
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
            return $names;
        }
        return array();
    }

    /**
     * Calls the helper (sudo -u bareos). $mode: preview | apply.
     * Errors carry error_fmt/error_args so the controller can translate them.
     */
    public function callHelper($mode, array $payload)
    {
        $payload['mode'] = $mode;
        $cmd = array('sudo', '-n', '-u', 'bareos', self::HELPER);
        $spec = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
        $proc = @proc_open($cmd, $spec, $pipes);
        if (!is_resource($proc)) {
            return $this->error('Could not run the helper %s.', array(self::HELPER));
        }
        fwrite($pipes[0], json_encode($payload));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        $result = json_decode($stdout, true);
        if (!is_array($result)) {
            $msg = trim($stderr) !== '' ? trim($stderr) : trim($stdout);
            if (stripos($msg, 'sudo') !== false || stripos($msg, 'password') !== false) {
                return $this->error("Helper failed: %s\n\nCheck the rule in /etc/sudoers.d/bareos-webui-wizard (see the README).", array($msg));
            }
            return $this->error('Helper failed: %s', array($msg));
        }
        return $result;
    }

    private function error($fmt, array $args)
    {
        return array('ok' => false, 'error' => vsprintf($fmt, $args), 'error_fmt' => $fmt, 'error_args' => $args);
    }

    public function reload(&$bsock)
    {
        return $bsock->send_command('reload', 0);
    }

    public function runFull(&$bsock, $job)
    {
        $out = $bsock->send_command('run job=' . $job . ' level=Full yes', 0);
        $jobid = preg_match('/JobId[=:\s]+(\d+)/', $out, $m) ? (int)$m[1] : null;
        return array('jobid' => $jobid, 'output' => $out);
    }

    public function statusClient(&$bsock, $client)
    {
        return $bsock->send_command('status client=' . $client, 0);
    }

    /* ---------------------------------------------------------- delete */

    /** Names of the backup jobs that can be offered for deletion. */
    public function getBackupJobs(&$bsock)
    {
        $names = $this->extractNames($bsock->send_command('.jobs type=B', 2));
        return array_values(array_filter($names, function ($n) {
            return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,126}$/', $n);
        }));
    }

    private function json(&$bsock, $cmd)
    {
        $data = Json::decode($bsock->send_command($cmd, 2), Json::TYPE_ARRAY);
        if (isset($data['error'])) {
            throw new \Exception($cmd . ': ' . ($data['error']['data']['messages']['error'][0] ?? $data['error']['message'] ?? 'error'));
        }
        return isset($data['result']) && is_array($data['result']) ? $data['result'] : array();
    }

    /**
     * Everything needed to decide what "delete job + data" does:
     * the job runs (catalog), their volumes, and whether each volume holds
     * only this job (exclusive: its file can be removed) or is shared.
     * $job must come from getBackupJobs() (it is used in commands).
     */
    public function getDeletePlan(&$bsock, $job)
    {
        $plan = array('jobs' => array(), 'volumes' => array(), 'running' => array(), 'bytes' => 0);
        $res = $this->json($bsock, 'list jobs job=' . $job);
        foreach ($res['jobs'] ?? array() as $j) {
            $plan['jobs'][] = $j;
            $plan['bytes'] += (int)$j['jobbytes'];
            if (!in_array($j['jobstatus'], array('T', 'W', 'E', 'e', 'f', 'A'), true)) {
                $plan['running'][] = $j['jobid'];
            }
        }
        foreach ($plan['jobs'] as $j) {
            $media = $this->json($bsock, 'list jobmedia jobid=' . (int)$j['jobid']);
            foreach ($media['jobmedia'] ?? array() as $m) {
                $plan['volumes'][$m['volumename']] = null;
            }
        }
        foreach (array_keys($plan['volumes']) as $vol) {
            $info = $this->json($bsock, 'list volume=' . $vol);
            $others = array();
            foreach ($this->json($bsock, 'list jobs volume=' . $vol)['jobs'] ?? array() as $j) {
                if ($j['name'] !== $job) {
                    $others[$j['name']] = true;
                }
                if (!in_array($j['jobstatus'], array('T', 'W', 'E', 'e', 'f', 'A'), true)) {
                    $plan['running'][] = $j['jobid'];
                }
            }
            $v = $info['volume'] ?? array();
            $plan['volumes'][$vol] = array(
                'name' => $vol,
                'status' => $v['volstatus'] ?? '?',
                'bytes' => (int)($v['volbytes'] ?? 0),
                'storage' => $v['storage'] ?? '',
                'pool' => $v['pool'] ?? '',
                'others' => array_keys($others),
                'exclusive' => !$others,
            );
        }
        $plan['running'] = array_values(array_unique($plan['running']));
        return $plan;
    }

    /* -------------------------------------------------------- storages */

    const RESTART_SD = '/usr/local/sbin/bareos-webui-restart-sd';

    /** Volume count and bytes per Media Type, from the catalog. */
    public function getVolumeStats(&$bsock)
    {
        $stats = array();
        $res = $this->json($bsock, 'list volumes');
        $walk = function ($node) use (&$walk, &$stats) {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['volumename'], $node['mediatype'])) {
                $mt = $node['mediatype'];
                $stats[$mt]['count'] = ($stats[$mt]['count'] ?? 0) + 1;
                $stats[$mt]['bytes'] = ($stats[$mt]['bytes'] ?? 0) + (int)($node['volbytes'] ?? 0);
                return;
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($res);
        return $stats;
    }

    /** JobIds that are running or waiting (a Storage Daemon restart would break them). */
    public function getActiveJobs(&$bsock)
    {
        $ids = array();
        foreach (array('R', 'C', 'F', 'S', 'm', 'M', 's', 'j', 'c', 'd', 't', 'p') as $st) {
            try {
                foreach ($this->json($bsock, 'list jobs jobstatus=' . $st)['jobs'] ?? array() as $j) {
                    $ids[] = $j['jobid'];
                }
            } catch (\Exception $e) {
                error_log('Wizard: ' . $e->getMessage());
            }
        }
        return array_values(array_unique($ids));
    }

    /** Restarts the Storage Daemon through the fixed sudo script. */
    public function restartStorageDaemon()
    {
        $proc = @proc_open(array('sudo', '-n', self::RESTART_SD), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        if (!is_resource($proc)) {
            return array('ok' => false, 'output' => 'sudo ' . self::RESTART_SD);
        }
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return array('ok' => proc_close($proc) === 0, 'output' => trim($out));
    }

    /** Sends a command (api 0) and returns its text output. */
    public function command(&$bsock, $cmd)
    {
        return trim($bsock->send_command($cmd, 0));
    }
}
