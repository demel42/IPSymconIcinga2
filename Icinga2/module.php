<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/common.php';  // globale Funktionen
require_once __DIR__ . '/../libs/local.php';   // lokale Funktionen

class Icinga2 extends IPSModuleStrict
{
    use Icinga2\StubsCommonLib;
    use Icinga2LocalLib;

    // höchstens so viele Bytes nimmt der WebHook an
    private static $hook_maxlen = 262144;

    public function __construct(int $InstanceID)
    {
        parent::__construct($InstanceID);

        $this->CommonConstruct(__DIR__);
    }

    public function __destruct()
    {
        $this->CommonDestruct();
    }

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('module_disable', false);

        $this->RegisterPropertyString('host', '');
        $this->RegisterPropertyInteger('port', 5665);
        $this->RegisterPropertyBoolean('use_https', true);
        $this->RegisterPropertyString('user', 'icinga2-director');
        $this->RegisterPropertyString('password', '');

        $this->RegisterPropertyString('hook', '/hook/Icinga2');
        $this->RegisterPropertyString('hook_user', '');
        $this->RegisterPropertyString('hook_password', '');

        $this->RegisterPropertyInteger('check_script', OBJECTID_INVALID);
        $this->RegisterPropertyInteger('event_script', OBJECTID_INVALID);
        $this->RegisterPropertyInteger('notify_script', OBJECTID_INVALID);

        $this->RegisterPropertyString('ignore_objects', json_encode([]));

        $this->RegisterPropertyInteger('update_interval', 60);

        $this->RegisterPresentationProperty();

        $this->RegisterAttributeString('UpdateInfo', json_encode([]));
        $this->RegisterAttributeString('ModuleStats', json_encode([]));

        $this->RegisterTimer('UpdateStatus', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateStatus", "");');

        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
    }

    public function Destroy(): void
    {
        if (IPS_InstanceExists($this->InstanceID) == false) {
            $this->CommonCleanupHook();
        }
        parent::Destroy();
    }

    private function CheckModuleConfiguration(): array
    {
        $r = [];

        $host = $this->ReadPropertyString('host');
        if ($host == '') {
            $this->SendDebug(__FUNCTION__, '"host" is needed', 0);
            $r[] = $this->Translate('Host must be specified');
        }
        $user = $this->ReadPropertyString('user');
        if ($user == '') {
            $this->SendDebug(__FUNCTION__, '"user" is needed', 0);
            $r[] = $this->Translate('Username must be specified');
        }

        $password = $this->ReadPropertyString('password');
        if ($password == '') {
            $this->SendDebug(__FUNCTION__, '"password" is needed', 0);
            $r[] = $this->Translate('Password must be specified');
        }

        $hook = $this->ReadPropertyString('hook');
        if ($hook != '' && $this->HookIsUsed($hook)) {
            $this->SendDebug(__FUNCTION__, '"hook" is already used', 0);
            $r[] = $this->Translate('Webhook is already used');
        }

        return $r;
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Variablenprofile nur ohne Darstellungen anlegen; vorhandene bleiben erhalten
        if ($this->UsePresentation() == false) {
            $this->InstallVarProfiles(false);
        }

        $propertyNames = ['check_script', 'event_script', 'notify_script'];
        $this->MaintainReferences($propertyNames);

        foreach ($this->GetIgnoreObjects() as $obj) {
            if ($this->IsValidID($obj['ObjectID'])) {
                $this->RegisterReference($obj['ObjectID']);
            }
        }

        if ($this->CheckPrerequisites() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(self::$IS_INVALIDPREREQUISITES);
            $this->MaintainHook(false);
            return;
        }

        if ($this->CheckUpdate() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(self::$IS_UPDATEUNCOMPLETED);
            $this->MaintainHook(false);
            return;
        }

        if ($this->CheckConfiguration() != false) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(self::$IS_INVALIDCONFIG);
            $this->MaintainHook(false);
            return;
        }

        $vpos = 0;
        $this->CommonMaintainVariable('BootTime', $this->Translate('Boot time'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, true);

        $vpos = 10;
        $this->CommonMaintainVariable('HostsUp', $this->Translate('hosts with state UP'), VARIABLETYPE_INTEGER, '', $vpos++, true);
        $this->CommonMaintainVariable('HostsDown', $this->Translate('hosts with state DOWN'), VARIABLETYPE_INTEGER, '', $vpos++, true);

        $vpos = 20;
        $this->CommonMaintainVariable('ServicesOk', $this->Translate('services with state OK'), VARIABLETYPE_INTEGER, '', $vpos++, true);
        $this->CommonMaintainVariable('ServicesWarning', $this->Translate('services with state WARNING'), VARIABLETYPE_INTEGER, '', $vpos++, true);
        $this->CommonMaintainVariable('ServicesCritical', $this->Translate('services with state CRITICAL'), VARIABLETYPE_INTEGER, '', $vpos++, true);

        $vpos = 100;
        $this->CommonMaintainVariable('LastUpdate', $this->Translate('Last update'), VARIABLETYPE_INTEGER, '~UnixTimestamp', $vpos++, true);

        $module_disable = $this->ReadPropertyBoolean('module_disable');
        if ($module_disable) {
            $this->MaintainTimer('UpdateStatus', 0);
            $this->MaintainStatus(IS_INACTIVE);
            $this->MaintainHook(false);
            return;
        }

        $this->MaintainStatus(IS_ACTIVE);

        $this->MaintainHook(true);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->SetUpdateInterval();
        }
    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);

        $data = $this->MigrateDecode($JSONData);
        if ($data == false) {
            return '';
        }
        $changed = $this->MigratePresentationProperty($data);
        return $changed ? $this->MigrateEncode($data) : '';
    }

    public function MessageSink(int $tstamp, int $senderID, int $message, array $data): void
    {
        parent::MessageSink($tstamp, $senderID, $message, $data);

        if ($message == IPS_KERNELMESSAGE && $data[0] == KR_READY) {
            $this->MaintainHook($this->GetBuffer('HookActive') == 'true');
            $module_disable = $this->ReadPropertyBoolean('module_disable');
            if ($module_disable == false) {
                $this->SetUpdateInterval();
            }
        }
    }

    private function SetUpdateInterval(): void
    {
        $sec = $this->ReadPropertyInteger('update_interval');
        $msec = $sec > 0 ? $sec * 1000 : 0;
        $this->MaintainTimer('UpdateStatus', $msec);
    }

    // WebHook registrieren bzw. abmelden; vor KR_READY nur vormerken, MessageSink() holt es dann nach.
    //   Ein zuvor registrierter, inzwischen geänderter Hook wird dabei abgemeldet (CommonMaintainHook())
    private function MaintainHook(bool $active): void
    {
        $this->SetBuffer('HookActive', $active ? 'true' : 'false');
        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->CommonMaintainHook($active ? $this->ReadPropertyString('hook') : '');
        }
    }

    private function GetFormElements()
    {
        $formElements = $this->GetCommonFormElements('Icinga2');

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            return $formElements;
        }

        $hook = $this->ReadPropertyString('hook');
        if ($this->ReadPropertyBoolean('module_disable') == false && $hook != '') {
            $hint = $this->HookOwnerHint($hook);
            if ($hint != '') {
                $formElements[] = [
                    'type'    => 'Label',
                    'bold'    => true,
                    'caption' => $hint,
                ];
            }
        }

        $hook_user = $this->ReadPropertyString('hook_user');
        $hook_password = $this->ReadPropertyString('hook_password');
        $hook_unprotected = $this->ReadPropertyString('hook') != '' && ($hook_user == '' || $hook_password == '');

        if ($hook_unprotected) {
            $formElements[] = [
                'type'    => 'Label',
                'bold'    => true,
                'caption' => 'Attention: the webhook is currently not protected by user and password and therefore accessible to anyone (e.g. via the Connect address)!'
            ];
        }

        $formElements[] = [
            'type'    => 'CheckBox',
            'name'    => 'module_disable',
            'caption' => 'Disable instance'
        ];

        $formElements[] = [
            'type'    => 'ExpansionPanel',
            'items'   => [
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'host',
                    'caption' => 'Host'
                ],
                [
                    'type'    => 'NumberSpinner',
                    'name'    => 'port',
                    'caption' => 'Port'
                ],
                [
                    'type'    => 'CheckBox',
                    'name'    => 'use_https',
                    'caption' => 'Use HTTPS'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'user',
                    'caption' => 'API-User'
                ],
                $this->GetSecretFormItem('password', 'API-Password'),
            ],
            'caption' => 'Access configuration',
        ];

        $formElements[] = [
            'type'     => 'ExpansionPanel',
            'expanded' => $hook_unprotected,
            'items'    => [
                [
                    'type'    => 'Label',
                    'caption' => 'Access to webhook'
                ],
                [
                    'type'    => 'ValidationTextBox',
                    'name'    => 'hook_user',
                    'caption' => 'User'
                ],
                $this->GetSecretFormItem('hook_password', 'Password'),
                [
                    'type'    => 'Label',
                    'caption' => 'script for webhook to use for ...'
                ],
                [
                    'type'    => 'SelectScript',
                    'width'   => '525px',
                    'name'    => 'check_script',
                    'caption' => ' ... "check"'
                ],
                [
                    'type'    => 'SelectScript',
                    'width'   => '525px',
                    'name'    => 'event_script',
                    'caption' => ' ... "event"'
                ],
                [
                    'type'    => 'SelectScript',
                    'width'   => '525px',
                    'name'    => 'notify_script',
                    'caption' => ' ... "notify"'
                ],
            ],
            'caption' => 'Webhook',
        ];

        $formElements[] = [
            'type'    => 'NumberSpinner',
            'name'    => 'update_interval',
            'caption' => 'Update interval',
            'minimum' => 0,
            'suffix'  => 'Seconds'
        ];

        $ignoreObjects = $this->GetIgnoreObjects();
        $formElements[] = [
            'type'     => 'ExpansionPanel',
            'items'    => [
                [
                    'type'     => 'List',
                    'name'     => 'ignore_objects',
                    'rowCount' => $this->FormRowCount($ignoreObjects),
                    'add'      => true,
                    'delete'   => true,
                    'columns'  => [
                        [
                            'caption' => 'Object',
                            'name'    => 'ObjectID',
                            'width'   => 'auto',
                            'add'     => OBJECTID_INVALID,
                            'edit'    => [
                                'type' => 'SelectObject',
                            ],
                        ],
                        [
                            'caption' => 'including children',
                            'name'    => 'with_childs',
                            'width'   => '200px',
                            'add'     => false,
                            'edit'    => [
                                'type' => 'CheckBox',
                            ],
                        ],
                    ],
                    'caption' => 'Objects to be ignored',
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'Ignored objects do not count as errors in the status check (instances, scripts, links, events, objects)',
                ],
            ],
            'caption'  => 'Status check',
        ];

        $formElements[] = $this->GetPresentationFormItem();

        $formElements = array_merge($formElements, $this->GetLoggingDebugFormElements(true));

        return $formElements;
    }

    private function GetFormActions()
    {
        $formActions = [];

        if ($this->GetStatus() == self::$IS_UPDATEUNCOMPLETED) {
            $formActions[] = $this->GetCompleteUpdateFormAction();

            $formActions[] = $this->GetInformationFormItem();
            $formActions[] = $this->GetReferencesFormAction();

            return $formActions;
        }

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Verify API-access',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "VerifyAccess", "");',
        ];

        $formActions[] = [
            'type'    => 'Button',
            'caption' => 'Update status',
            'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "UpdateStatus", "");',
        ];

        $formActions[] = $this->GetReferencesFormAction();

        return $formActions;
    }

    private function LocalRequestAction($ident, $value)
    {
        $r = false;
        switch ($ident) {
            case 'VerifyAccess':
                $this->VerifyAccess();
                $r = true;
                break;
            case 'UpdateStatus':
                $this->UpdateStatus();
                $r = true;
                break;
            default:
                break;
        }
        return $r;
    }

    public function RequestAction(string $ident, mixed $value): void
    {
        if ($this->LocalRequestAction($ident, $value)) {
            return;
        }
        if ($this->CommonRequestAction($ident, $value)) {
            return;
        }
        switch ($ident) {
            default:
                $this->SendDebug(__FUNCTION__, 'invalid ident ' . $ident, 0);
                break;
        }
    }

    private function UpdateStatus(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            return;
        }

        $data = '';
        $statuscode = $this->do_HttpRequest('status', '', '', 'POST', $data);
        if ($statuscode == 0) {
            if (isset($data['results'])) {
                foreach ($data['results'] as $item) {
                    if ($item['name'] != 'CIB') {
                        continue;
                    }
                    $status = $item['status'];
                    $this->SendDebug(__FUNCTION__, 'name=' . $item['name'] . ', status=' . print_r($status, true), 0);

                    $n_hosts_up = $status['num_hosts_up'];
                    $this->SetValue('HostsUp', $n_hosts_up);
                    $n_hosts_down = $status['num_hosts_down'];
                    $this->SetValue('HostsDown', $n_hosts_down);

                    $n_services_ok = $status['num_services_ok'];
                    $this->SetValue('ServicesOk', $n_services_ok);
                    $n_services_warning = $status['num_services_warning'];
                    $this->SetValue('ServicesWarning', $n_services_warning);
                    $n_services_critical = $status['num_services_critical'];
                    $this->SetValue('ServicesCritical', $n_services_critical);

                    $boot_ts = time() - $status['uptime'];
                    $this->SetValue('BootTime', $boot_ts);

                    $this->SetValue('LastUpdate', time());

                    break;
                }
            } else {
                $statuscode = self::$IS_INVALIDDATA;
            }
        }

        $this->MaintainStatus($statuscode ? $statuscode : IS_ACTIVE);
    }

    private function VerifyAccess(): void
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $msg = $this->GetStatusText();
            $this->PopupMessage($msg);
            return;
        }

        $s_hosts = 0;
        $s_services = 0;
        $boot_ts = 0;

        $msg = '';
        $statuscode = 0;

        $data = '';
        $statuscode = $this->do_HttpRequest('status', '', '', 'POST', $data);
        if ($statuscode == 0) {
            if (isset($data['results'])) {
                foreach ($data['results'] as $item) {
                    if ($item['name'] != 'CIB') {
                        continue;
                    }
                    $status = $item['status'];
                    $n_hosts_up = $status['num_hosts_up'];
                    $n_hosts_down = $status['num_hosts_down'];
                    $s_hosts = $n_hosts_up . ' up';
                    if ($n_hosts_down) {
                        $s_hosts .= ', ' . $n_hosts_down . ' down';
                    }

                    $n_services_ok = $status['num_services_ok'];
                    $n_services_warning = $status['num_services_warning'];
                    $n_services_critical = $status['num_services_critical'];
                    $s_services = $n_services_ok . ' ok';
                    if ($n_services_warning) {
                        $s_services .= ', ' . $n_services_warning . ' warn';
                    }
                    if ($n_services_critical) {
                        $s_services .= ', ' . $n_services_critical . ' crit';
                    }

                    $boot_ts = time() - (int) $status['uptime'];
                    break;
                }
            } else {
                $statuscode = self::$IS_INVALIDDATA;
            }
        }

        if ($statuscode) {
            $msg = $this->Translate('access failed') . ':' . PHP_EOL;
            $msg .= '  ';
        } else {
            $msg = $this->Translate('access ok') . ':' . PHP_EOL;
        }
        switch ($statuscode) {
            case self::$IS_INVALIDCONFIG:
                $msg .= $this->Translate('invalid configuration');
                break;
            case self::$IS_FORBIDDEN:
                $msg .= $this->Translate('access forbidden');
                break;
            case self::$IS_SERVERERROR:
                $msg .= $this->Translate('server error');
                break;
            case self::$IS_HTTPERROR:
                $msg .= $this->Translate('http error');
                break;
            case self::$IS_INVALIDDATA:
                $msg .= $this->Translate('invalid data');
                break;
            default:
                $msg .= '  ' . $this->Translate('started') . ': ' . date('d.m.Y H:i', $boot_ts) . PHP_EOL;
                $msg .= '  ' . $this->Translate('hosts') . ': ' . $s_hosts . PHP_EOL;
                $msg .= '  ' . $this->Translate('services') . ': ' . $s_services . PHP_EOL;
                break;
        }

        if ($statuscode > 0) {
            $this->MaintainStatus($statuscode);
        }

        $this->PopupMessage($msg);
    }

    private function do_HttpRequest($cmd, $args, $postdata, $mode, &$result)
    {
        if ($this->CheckStatus() == self::$STATUS_INVALID) {
            $this->SendDebug(__FUNCTION__, $this->GetStatusText() . ' => skip', 0);
            $result = '';
            return $this->GetStatus();
        }

        $host = $this->ReadPropertyString('host');
        $port = $this->ReadPropertyInteger('port');
        $use_https = $this->ReadPropertyBoolean('use_https');
        $user = $this->ReadPropertyString('user');
        $password = $this->ReadPropertyString('password');

        $url = ($use_https ? 'https://' : 'http://') . $host . ':' . $port . '/v1/' . $cmd;

        if ($args != '') {
            foreach ($args as $arg => $value) {
                $url .= '&' . $arg;
                if ($value != '') {
                    $url .= '=' . rawurlencode($value);
                }
            }
        }

        $header = [];
        $header[] = 'Accept: application/json; charset=utf-8';

        if ($postdata != '') {
            $header[] = 'Content-Type: application/json';
            $postdata = json_encode($postdata);
        }

        if ($mode == 'POST') {
            $header[] = 'X-HTTP-Method-Override: GET';
        }

        $this->SendDebug(__FUNCTION__, 'http: url=' . $url . ', mode=' . $mode . ', auth=' . $this->MaskSecrets($user . ':' . $password, [$password]), 0);
        $this->SendDebug(__FUNCTION__, '  header=' . print_r($header, true), 0);
        if ($postdata != '') {
            $this->SendDebug(__FUNCTION__, '  postdata=' . $postdata, 0);
        }

        $time_start = microtime(true);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        curl_setopt($ch, CURLOPT_USERPWD, $user . ':' . $password);
        switch ($mode) {
            case 'GET':
                break;
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $mode);
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $mode);
                break;
        }
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $cdata = curl_exec($ch);
        $cerrno = curl_errno($ch);
        $cerror = $cerrno ? curl_error($ch) : '';
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $duration = round(microtime(true) - $time_start, 2);
        $this->SendDebug(__FUNCTION__, ' => errno=' . $cerrno . ', httpcode=' . $httpcode . ', duration=' . $duration . 's', 0);
        $this->SendDebug(__FUNCTION__, '    cdata=' . $cdata, 0);

        $statuscode = 0;
        $err = '';
        $result = '';
        if ($cerrno) {
            $statuscode = self::$IS_SERVERERROR;
            $err = 'got curl-errno ' . $cerrno . ' (' . $cerror . ')';
        } elseif ($httpcode != 200) {
            if ($httpcode == 403) {
                $statuscode = self::$IS_FORBIDDEN;
                $err = 'got http-code ' . $httpcode . ' (forbidden)';
            } elseif ($httpcode >= 500 && $httpcode <= 599) {
                $statuscode = self::$IS_SERVERERROR;
                $err = 'got http-code ' . $httpcode . ' (server error)';
            } else {
                $statuscode = self::$IS_HTTPERROR;
                $err = 'got http-code ' . $httpcode . ' (' . $this->HttpCode2Text($httpcode) . ')';
            }
        } else {
            $result = @json_decode((string) $cdata, true);
            if (is_array($result) == false) {
                $result = '';
                $statuscode = self::$IS_INVALIDDATA;
                $err = 'malformed response';
            }
        }

        if ($statuscode) {
            $this->LogMessage('url=' . $url . ' => statuscode=' . $statuscode . ', err=' . $err, KL_WARNING);
            $this->SendDebug(__FUNCTION__, ' => statuscode=' . $statuscode . ', err=' . $err, 0);
        }

        return $statuscode;
    }

    // Nummer der aktuellsten Meldung im Ringpuffer, false falls nicht verfügbar
    private function GetSnapshotCounter()
    {
        if (function_exists('IPS_GetSnapshotChanges') == false) {
            return false;
        }
        $r = @IPS_GetSnapshotChanges(0);
        $snapshot = @json_decode((string) $r, true);
        if (is_array($snapshot) == false) {
            return false;
        }
        return $snapshot[0]['TimeStamp'] ?? false;
    }

    // Meldungen seit $counter, false bei Fehler (z. B. Ringpuffer übergelaufen, Neustart)
    private function GetSnapshotChanges(int $counter): false|array
    {
        if (function_exists('IPS_GetSnapshotChanges') == false) {
            return false;
        }
        $r = @IPS_GetSnapshotChanges($counter);
        $snapshot = @json_decode((string) $r, true);
        if (is_array($snapshot) == false) {
            return false;
        }
        return $snapshot;
    }

    // Liste "ignore_objects" (ObjectID, with_childs)
    private function GetIgnoreObjects(): array
    {
        $list = @json_decode((string) $this->ReadPropertyString('ignore_objects'), true);
        if (is_array($list) == false) {
            return [];
        }
        $objs = [];
        foreach ($list as $obj) {
            $objs[] = [
                'ObjectID'    => (int) ($obj['ObjectID'] ?? OBJECTID_INVALID),
                'with_childs' => (bool) ($obj['with_childs'] ?? false),
            ];
        }
        return $objs;
    }

    // bei der Statusprüfung zu ignorierende Objekt-IDs (als Schlüssel), ggfs. mit allen untergeordneten Objekten
    private function GetIgnoredObjectIDs(): array
    {
        $ids = [];
        foreach ($this->GetIgnoreObjects() as $obj) {
            $oid = $obj['ObjectID'];
            if ($this->IsValidID($oid) == false || IPS_ObjectExists($oid) == false) {
                continue;
            }
            $ids[$oid] = true;
            if ($obj['with_childs']) {
                $this->AddChildrenIDs($oid, $ids);
            }
        }
        return $ids;
    }

    private function AddChildrenIDs(int $oid, array &$ids): void
    {
        foreach (IPS_GetChildrenIDs($oid) as $cid) {
            if (isset($ids[$cid])) {
                continue;
            }
            $ids[$cid] = true;
            $this->AddChildrenIDs($cid, $ids);
        }
    }

    protected function PerformCheck($jdata)
    {
        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskSecrets($jdata, [$this->ReadPropertyString('hook_password')], ['webhook_user', 'webhook_password']), 0);

        $check_script = $this->ReadPropertyInteger('check_script');
        if (IPS_ScriptExists($check_script)) {
            $jdata['InstanceID'] = $this->InstanceID;
            $ret = IPS_RunScriptWaitEx($check_script, $jdata);
            $scriptName = IPS_GetName($check_script);
            $this->SendDebug(__FUNCTION__, 'scripts=' . $scriptName . ', ret=' . print_r($ret, true), 0);
            return $ret;
        }

        $mode = $_POST['mode'] ?? '';
        if ($mode != 'status') {
            return false;
        }

        $now = time();

        $counter = false;
        $tstamp = 0;
        $n_messages = 0;
        $n_updates = 0;
        $n_logs = 0;
        $mps = 0;
        $ups = 0;
        $lps = 0;
        $d = $this->GetBuffer('snapshot');
        $this->SendDebug(__FUNCTION__, 'GetBuffer(snapshot)=' . $d, 0);
        if ($d != false) {
            $j = @json_decode($d, true);
            if ($j != false) {
                $counter = $j['counter'] ?? false;
                $tstamp = (int) ($j['tstamp'] ?? 0);
            }
        }
        // messages/s ergibt sich aus der Differenz der fortlaufenden Meldungsnummer, auch wenn der Ringpuffer
        // inzwischen übergelaufen ist; updates/s und logs/s nur, wenn die Meldungen noch im Ringpuffer stehen
        $old_counter = $counter;
        $snapshot = false;
        if ($old_counter !== false) {
            $snapshot = $this->GetSnapshotChanges((int) $old_counter);
            if ($snapshot === false) {
                $this->SendDebug(__FUNCTION__, 'unable to get snapshot (#' . $old_counter . '), only messages/s', 0);
                $counter = false;
            } else {
                foreach ($snapshot as $obj) {
                    $id = (int) ($obj['Message'] ?? 0);
                    $base_n = floor($id / 100) * 100;
                    switch ($base_n) {
                        case IPS_LOGMESSAGE:
                            $n_logs++;
                            break;
                        case IPS_VARIABLEMESSAGE:
                            $n_updates++;
                            break;
                    }
                }
                $n = count($snapshot);
                if ($n > 0) {
                    $counter = $snapshot[$n - 1]['TimeStamp'] ?? $counter;
                }
            }
        }
        if ($counter === false) {
            $counter = $this->GetSnapshotCounter();
        }
        if ($counter === false) {
            $this->SendDebug(__FUNCTION__, 'snapshot not available, skip rates', 0);
            $this->SetBuffer('snapshot', '');
        } else {
            $dif = $now - $tstamp;
            // nach einem Neustart von Symcon beginnt die Meldungsnummer neu
            if ($old_counter !== false && $counter >= $old_counter && $dif > 0) {
                $n_messages = $counter - $old_counter;
                $mps = floor($n_messages / $dif * 100) / 100;
                if ($snapshot !== false) {
                    $ups = floor($n_updates / $dif * 100) / 100;
                    $lps = floor($n_logs / $dif * 100) / 100;
                }
            }
            $j = [
                'counter'=> $counter,
                'tstamp' => $now
            ];
            $d = json_encode($j);
            $this->SetBuffer('snapshot', $d);
            $this->SendDebug(__FUNCTION__, 'SetBuffer(snapshot)=' . $d, 0);
        }

        $startTime = IPS_GetKernelStartTime();

        $version = IPS_GetKernelVersion();

        $threadList = IPS_GetScriptThreadList();
        $threadCount = 0;
        foreach ($threadList as $t => $i) {
            $thread = IPS_GetScriptThread($i);
            $ScriptID = $thread['ScriptID'];
            if ($ScriptID != 0) {
                $threadCount++;
            }
        }

        $timerCount = 0;
        $timer1MinCount = 0;
        $timer5MinCount = 0;
        $timerList = IPS_GetTimerList();
        foreach ($timerList as $t) {
            $timer = IPS_GetTimer($t);
            $next_run = $timer['NextRun'];
            if ($next_run == 0) {
                continue;
            }
            $timerCount++;
            $delay = $next_run - $now;
            if ($delay < 60) {
                $timer1MinCount++;
            } elseif ($delay < 300) {
                $timer5MinCount++;
            }
        }

        $ignoredIDs = $this->GetIgnoredObjectIDs();
        $this->SendDebug(__FUNCTION__, 'ignored objects=' . count($ignoredIDs), 0);

        $instanceList = IPS_GetInstanceList();
        $instanceCount = count($instanceList);
        $instanceError = 0;
        foreach ($instanceList as $id) {
            $instance = IPS_GetInstance($id);
            $instanceStatus = $instance['InstanceStatus'];
            if ($instanceStatus <= IS_NOTCREATED) {
                continue;
            }
            $loc = IPS_GetLocation($id);
            if (isset($ignoredIDs[$id])) {
                $this->SendDebug(__FUNCTION__, 'instance=' . $loc . ', status=' . $instanceStatus . ' => ignored', 0);
                continue;
            }
            $instanceError++;
            $this->SendDebug(__FUNCTION__, 'instance=' . $loc . ', status=' . $instanceStatus, 0);
        }

        $scriptList = IPS_GetScriptList();
        $scriptCount = count($scriptList);
        $scriptError = 0;
        foreach ($scriptList as $id) {
            $script = IPS_GetScript($id);
            if ($script['ScriptIsBroken'] == false) {
                continue;
            }
            $loc = IPS_GetLocation($id);
            if (isset($ignoredIDs[$id])) {
                $this->SendDebug(__FUNCTION__, 'script=' . $loc . ', status=broken => ignored', 0);
                continue;
            }
            $scriptError++;
            $this->SendDebug(__FUNCTION__, 'script=' . $loc . ', status=broken', 0);
        }

        $objectList = IPS_GetObjectList();
        $objectCount = count($objectList);
        $objectError = 0;
        foreach ($objectList as $id) {
            $obj = IPS_GetObject($id);
            $ok = true;
            $pid = $obj['ParentID'];
            if ($pid != 0 && IPS_ObjectExists($pid) == false) {
                $ok = false;
            }
            $cids = $obj['ChildrenIDs'];
            foreach ($cids as $cid) {
                if (IPS_ObjectExists($cid) == false) {
                    $ok = false;
                }
            }
            if ($ok) {
                continue;
            }
            $loc = IPS_GetLocation($id);
            if (isset($ignoredIDs[$id])) {
                $this->SendDebug(__FUNCTION__, 'object=' . $loc . ', status=parent/children missing => ignored', 0);
                continue;
            }
            $objectError++;
            $this->SendDebug(__FUNCTION__, 'object=' . $loc . ', status=parent/children missing', 0);
        }

        $linkList = IPS_GetLinkList();
        $linkCount = count($linkList);
        $linkError = 0;
        foreach ($linkList as $id) {
            $link = IPS_GetLink($id);
            if (IPS_ObjectExists($link['TargetID'])) {
                continue;
            }
            $loc = IPS_GetLocation($id);
            if (isset($ignoredIDs[$id])) {
                $this->SendDebug(__FUNCTION__, 'link=' . $loc . ', status=target missing => ignored', 0);
                continue;
            }
            $linkError++;
            $this->SendDebug(__FUNCTION__, 'link=' . $loc . ', status=target missing', 0);
        }

        $eventList = IPS_GetEventList();
        $eventCount = count($eventList);
        $eventActive = 0;
        $eventError = 0;
        foreach ($eventList as $id) {
            $event = IPS_GetEvent($id);
            $ok = true;
            $varID = $event['TriggerVariableID'];
            if ($event['EventActive']) {
                $eventActive++;
            }
            if ($varID == 0 || IPS_ObjectExists($varID)) {
                continue;
            }
            $loc = IPS_GetLocation($id);
            if (isset($ignoredIDs[$id])) {
                $this->SendDebug(__FUNCTION__, 'event=' . $loc . ', status=object missing => ignored', 0);
                continue;
            }
            $this->SendDebug(__FUNCTION__, 'event=' . $loc . ', status=object missing', 0);
            $eventError++;
        }

        $moduleList = IPS_GetModuleList();
        $moduleCount = count($moduleList);

        $varList = IPS_GetVariableList();
        $varCount = count($varList);

        $this->SendDebug(
            __FUNCTION__,
            'threadCount=' . $threadCount .
                    ', timerCount=' . $timerCount . ' (1m=' . $timer1MinCount . ', 5m=' . $timer5MinCount . ')' .
                    ', instanceCount=' . $instanceCount . ', instanceError=' . $instanceError .
                    ', scriptCount=' . $scriptCount . ', scriptError=' . $scriptError .
                    ', linkCount=' . $linkCount . ', linkError=' . $linkError .
                    ', objectCount=' . $objectCount . ', objectError=' . $objectError .
                    ', eventCount=' . $eventCount . ', eventActive=' . $eventActive . ', eventError=' . $eventError .
                    ', modulCount=' . $moduleCount .
                    ', varCount=' . $varCount .
                    ', messagesCount=' . $n_messages . ', messages/s=' . $mps .
                    ', updatesCount=' . $n_updates . ', updates/s=' . $ups .
                    ', logsCount=' . $n_logs . ', logs/s=' . $lps .
                    '',
            0
        );

        $status = 'OK';

        $info = 'started ' . date('d.m.Y H:i', $startTime);
        $info .= ', threads=' . $threadCount;
        $info .= ', timer=' . $timerCount;
        if ($instanceError) {
            $info .= ', invalid instances=' . $instanceError;
            $status = 'WARNING';
        }
        if ($linkError) {
            $info .= ', broken links=' . $linkError;
            $status = 'WARNING';
        }
        if ($scriptError) {
            $info .= ', faulty scripts=' . $scriptError;
            $status = 'WARNING';
        }
        if ($eventError) {
            $info .= ', invalid events=' . $eventError;
            $status = 'WARNING';
        }
        $info .= ', messages/s=' . $mps;
        $info .= ', updates/s=' . $ups;
        $info .= ', logs/s=' . $lps;

        $perfdata = [];
        $perfdata['threads'] = $threadCount;
        $perfdata['timer'] = $timerCount;
        $perfdata['timer_1m'] = $timer1MinCount;
        $perfdata['timer_5m'] = $timer5MinCount;
        $perfdata['mps'] = $mps;
        $perfdata['ups'] = $ups;
        $perfdata['lps'] = $lps;

        /*
        $perfdata['instanceCount'] = $instanceCount;
        $perfdata['instanceError'] = $instanceError;
        $perfdata['scriptCount'] = $scriptCount;
        $perfdata['scriptError'] = $scriptError;
        $perfdata['linkCount'] = $linkCount;
        $perfdata['linkError'] = $linkError;
        $perfdata['objectCount'] = $objectCount;
        $perfdata['objectError'] = $objectError;
        $perfdata['eventCount'] = $eventCount;
        $perfdata['eventActive'] = $eventActive;
        $perfdata['eventError'] = $eventError;
        $perfdata['moduleCount'] = $moduleCount;
        $perfdata['varCount'] = $varCount;
         */

        $jret = [
            'status'   => $status,
            'info'     => $info,
            'perfdata' => $perfdata,
        ];
        return json_encode($jret);
    }

    protected function ProcessEvent($jdata)
    {
        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskSecrets($jdata, [$this->ReadPropertyString('hook_password')], ['webhook_user', 'webhook_password']), 0);

        $event_script = $this->ReadPropertyInteger('event_script');
        if (IPS_ScriptExists($event_script)) {
            $jdata['InstanceID'] = $this->InstanceID;
            $ret = IPS_RunScriptWaitEx($event_script, $jdata);
            $scriptName = IPS_GetName($event_script);
            $this->SendDebug(__FUNCTION__, 'scripts=' . $scriptName . ', ret=' . print_r($ret, true), 0);
            return $ret;
        }

        $this->SendDebug(__FUNCTION__, 'missing event_script, abort', 0);
        return false;
    }

    protected function SendNotification($jdata)
    {
        $this->SendDebug(__FUNCTION__, 'jdata=' . $this->MaskSecrets($jdata, [$this->ReadPropertyString('hook_password')], ['webhook_user', 'webhook_password']), 0);

        $notify_script = $this->ReadPropertyInteger('notify_script');
        if (IPS_ScriptExists($notify_script)) {
            $jdata['InstanceID'] = $this->InstanceID;
            $ret = IPS_RunScriptWaitEx($notify_script, $jdata);
            $scriptName = IPS_GetName($notify_script);
            $this->SendDebug(__FUNCTION__, 'scripts=' . $scriptName . ', ret=' . print_r($ret, true), 0);
            return $ret;
        }

        $this->SendDebug(__FUNCTION__, 'missing notify_script, abort', 0);
        return false;
    }

    protected function ProcessHookData(): void
    {
        $hook_user = $this->ReadPropertyString('hook_user');
        $hook_password = $this->ReadPropertyString('hook_password');

        $this->SendDebug(__FUNCTION__, '_SERVER=' . $this->MaskSecrets($_SERVER, [$hook_password]), 0);
        $this->SendDebug(__FUNCTION__, '_POST=' . $this->MaskSecrets($_POST, [$hook_password], ['webhook_user']), 0);

        if ($this->ReadPropertyBoolean('module_disable')) {
            $this->SendDebug(__FUNCTION__, 'instance is disabled', 0);
            http_response_code(503);
            die('Instance is disabled!');
        }

        // die Rohdaten nur bis knapp über die Grenze lesen (die POST-Felder hat Symcon schon zerlegt)
        $raw = (string) file_get_contents('php://input', false, null, 0, self::$hook_maxlen + 1);
        if (strlen($raw) > self::$hook_maxlen) {
            $this->SendDebug(__FUNCTION__, 'data exceeds ' . self::$hook_maxlen . ' bytes', 0);
            http_response_code(413);
            die('Payload too large');
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (substr($uri, -1) == '/') {
            http_response_code(404);
            die('File not found!');
        }
        if ($hook_user != '' || $hook_password != '') {
            $auth_user = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
            $auth_pw = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');
            if (hash_equals($hook_user, $auth_user) == false || hash_equals($hook_password, $auth_pw) == false) {
                header('WWW-Authenticate: Basic Realm="Icinga2 WebHook"');
                header('HTTP/1.0 401 Unauthorized');
                echo 'Authorization required';
                return;
            }
        }
        // ältere Plugin-Scripte schicken die WebHook-Zugangsdaten auch als POST-Felder mit
        unset($_POST['webhook_user'], $_POST['webhook_password']);

        if ($uri == $this->ReadPropertyString('hook')) {
            $proc = $_POST['proc'] ?? '';
            $this->SendDebug(__FUNCTION__, 'proc: ' . $proc, 0);
            switch ($proc) {
                case 'check':
                    $ret = $this->PerformCheck($_POST);
                    break;
                case 'notify':
                    $ret = $this->SendNotification($_POST);
                    break;
                case 'event':
                    $ret = $this->ProcessEvent($_POST);
                    break;
                default:
                    $ret = false;
                    break;
            }

            if ($ret == false) {
                http_response_code(404);
                die('Proc not found!');
            }
            $this->SendDebug(__FUNCTION__, 'ret=' . $ret, 0);
            echo $ret . PHP_EOL;
            return;
        }
        http_response_code(404);
        die('File not found!');
    }

    public function QueryObject(string $obj, string $query): string|false
    {
        $data = '';
        $statuscode = $this->do_HttpRequest('objects/' . $obj, '', json_decode($query), 'POST', $data);
        if ($statuscode == 0 && isset($data['results'])) {
            return json_encode($data['results']);
        }
        return false;
    }

    public function Query4Host(string $hosts): string|false
    {
        if ($hosts != '') {
            $h = @json_decode($hosts, true);
            if (is_array($h) == false) {
                $h = [$hosts];
            }
            $query = [
                'filter'      => ['host.name in hosts'],
                'filter_vars' => ['hosts' => $h],
            ];
            $data = '';
            $statuscode = $this->do_HttpRequest('objects/hosts', '', $query, 'POST', $data);
            if ($statuscode == 0 && isset($data['results'])) {
                return json_encode($data['results']);
            }
        }
        return false;
    }

    public function Query4Service(string $services, string $hosts): string|false
    {
        if ($services != '') {
            $s = @json_decode($services, true);
            if (is_array($s) == false) {
                $s = [$services];
            }
        } else {
            $s = '';
        }

        if ($hosts != '') {
            $h = @json_decode($hosts, true);
            if (is_array($h) == false) {
                $h = [$hosts];
            }
        } else {
            $h = '';
        }

        if ($s != '' && $h != '') {
            $query = [
                'joins'       => ['host'],
                'filter'      => ['host.name in hosts && service.name in services'],
                'filter_vars' => ['hosts' => $h, 'services' => $s],
            ];
        } elseif ($s != '') {
            $query = [
                'joins'       => ['host'],
                'filter'      => ['service.name in services'],
                'filter_vars' => ['services' => $s],
            ];
        } elseif ($h != '') {
            $query = [
                'joins'       => ['host'],
                'filter'      => ['host.name in hosts'],
                'filter_vars' => ['hosts' => $h],
            ];
        } else {
            $query = '';
        }
        if ($query != '') {
            $data = '';
            $statuscode = $this->do_HttpRequest('objects/services', '', $query, 'POST', $data);
            if ($statuscode == 0 && isset($data['results'])) {
                return json_encode($data['results']);
            }
        }
        return false;
    }
}
