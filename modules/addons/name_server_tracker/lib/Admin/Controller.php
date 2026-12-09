<?php

namespace WHMCS\Module\Addon\NameServerTracker\Admin;

use WHMCS\Database\Capsule;

/**
 * Admin controller for the Name Server Tracker addon.
 *
 * All values originating outside this module are treated as untrusted.
 */
class Controller
{
    public function index($vars)
    {
        $moduleLink = isset($vars['modulelink']) && is_string($vars['modulelink'])
            ? $vars['modulelink'] : '';
        $success = isset($_GET['success']) && $_GET['success'] === '1';

        $sharedServers = Capsule::table('tblservers')
            ->select(
                'id', 'hostname', 'ipaddress',
                'nameserver1', 'nameserver2', 'nameserver3', 'nameserver4', 'nameserver5',
                'nameserver1ip', 'nameserver2ip', 'nameserver3ip', 'nameserver4ip', 'nameserver5ip'
            )
            ->whereNotNull('nameserver1')
            ->get()
            ->toArray();

        $query = Capsule::table('tblhosting')
            ->leftJoin('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
            ->leftJoin('tblclients', 'tblhosting.userid', '=', 'tblclients.id')
            ->select(
                'tblhosting.id', 'tblhosting.domain as hostname',
                'tblhosting.dedicatedip as ipaddress',
                'tblhosting.ns1 as nameserver1', 'tblhosting.ns2 as nameserver2',
                'tblhosting.userid', 'tblclients.firstname', 'tblclients.lastname',
                'tblclients.companyname'
            )
            ->whereNotNull('tblhosting.ns1')
            ->where('tblproducts.type', 'server')
            ->where('tblhosting.domainstatus', '=', 'Active')
            ->where('tblhosting.ns1', '!=', 'ns1')
            ->where('tblhosting.ns1', '!=', 'none');

        $nsDomain = isset($vars['nsdomain']) && is_string($vars['nsdomain'])
            ? trim($vars['nsdomain']) : '';
        if ($nsDomain !== '') {
            // Query-builder bindings prevent SQL injection. The configured suffix
            // is configuration data, not SQL syntax.
            $query->where('tblhosting.ns1', 'LIKE', '%' . $nsDomain);
        }
        $dedicatedServers = $query->get()->toArray();

        $manualEntries = Capsule::table('mod_name_server_tracker')
            ->select(
                'id', 'nameserver as nameserver1', 'ip as ipaddress',
                'server_hostname as hostname', 'created_at as customentry'
            )
            ->get()
            ->toArray();

        foreach ($sharedServers as $entry) {
            $entry->_source = 'shared';
        }
        foreach ($dedicatedServers as $entry) {
            $entry->_source = 'hosting';
        }
        foreach ($manualEntries as $entry) {
            $entry->_source = 'manual';
        }

        $allNameservers = array_merge($sharedServers, $dedicatedServers, $manualEntries);
        usort($allNameservers, function ($a, $b) {
            $left = $this->nameserverNumber(isset($a->nameserver1) ? $a->nameserver1 : '');
            $right = $this->nameserverNumber(isset($b->nameserver1) ? $b->nameserver1 : '');
            if ($left === $right) {
                return strcasecmp((string) (isset($a->nameserver1) ? $a->nameserver1 : ''),
                    (string) (isset($b->nameserver1) ? $b->nameserver1 : ''));
            }
            return ($left < $right) ? -1 : 1;
        });

        $rows = '';
        foreach ($allNameservers as $entry) {
            $source = isset($entry->_source) ? $entry->_source : '';
            $userId = isset($entry->userid) ? (int) $entry->userid : 0;
            $recordId = isset($entry->id) ? (int) $entry->id : 0;
            $hostname = isset($entry->hostname) ? $entry->hostname : '';
            $ipAddress = isset($entry->ipaddress) ? $entry->ipaddress : '';
            $company = isset($entry->companyname) ? $entry->companyname : '';

            if ($source === 'hosting' && $userId > 0) {
                $itemUrl = $this->adminUrl('clientsservices.php') . '?userid=' . $userId . '&id=' . $recordId;
                $clientUrl = $this->adminUrl('clientssummary.php') . '?userid=' . $userId;
                $clientName = trim(
                    (string) (isset($entry->firstname) ? $entry->firstname : '') . ' ' .
                    (string) (isset($entry->lastname) ? $entry->lastname : '')
                );
                $clientInfo = '<a href="' . $this->e($clientUrl) . '">' .
                    $this->e($clientName !== '' ? $clientName : 'Client') . '</a>';
                $companyHtml = $this->e($company);
            } elseif ($source === 'manual') {
                $itemUrl = '';
                $clientInfo = '<em>System Server</em>';
                $companyHtml = '<em>' . $this->e($this->companyName()) . '</em>';
            } else {
                $itemUrl = $this->adminUrl('configservers.php') . '?action=manage&id=' . $recordId;
                $clientInfo = '<em>Shared Server</em>';
                $companyHtml = '<em>' . $this->e($this->companyName()) . '</em>';
            }

            $nameServers = array();
            for ($i = 1; $i <= 5; $i++) {
                $nameField = 'nameserver' . $i;
                $ipField = 'nameserver' . $i . 'ip';
                if (!isset($entry->$nameField) || $entry->$nameField === '') {
                    if ($i === 1) {
                        continue;
                    }
                    break;
                }
                $nsIp = isset($entry->$ipField) && $entry->$ipField !== ''
                    ? $entry->$ipField : $ipAddress;
                $nameServers[] = array($entry->$nameField, $nsIp);
            }

            foreach ($nameServers as $nameServer) {
                $nameHtml = $this->e($nameServer[0]);
                // DataTables uses data-order for sorting, avoiding lexicographic
                // ordering of nameserver labels such as ns1, ns5, ns10, ns100.
                $nameServerSortOrder = $this->nameserverNumber($nameServer[0]);
                if ($nameServerSortOrder === PHP_INT_MAX) {
                    $nameServerSortOrder = 2147483647;
                }
                $ipHtml = $this->e($nameServer[1]);
                $hostHtml = $this->e($hostname);
                if ($itemUrl !== '') {
                    $hostHtml = '<a href="' . $this->e($itemUrl) . '">' . $hostHtml . '</a>';
                }
                $deleteAction = '';
                if ($source === 'manual' && $recordId > 0) {
                    $deleteAction = ' <form method="post" action="' . $this->e($moduleLink) .
                        '" class="nst-inline-form" onsubmit="return confirm(\'Delete this entry?\');">' .
                        '<input type="hidden" name="action" value="delete">' .
                        '<input type="hidden" name="deleteid" value="' . $recordId . '">' .
                        '<input type="hidden" name="token" value="' . $this->e($this->adminToken()) . '">' .
                        '<button type="submit" class="btn btn-link btn-xs" aria-label="Delete entry">' .
                        '<i class="fas fa-trash-alt" aria-hidden="true"></i></button></form>';
                }
                $rows .= '<tr><td data-order="' . (int) $nameServerSortOrder . '">' . $nameHtml . $deleteAction . '</td><td>' . $ipHtml .
                    '</td><td>' . $hostHtml . '</td><td class="clientid" data-client-id="' .
                    $userId . '">' . $clientInfo . '</td><td class="organization">' .
                    $companyHtml . '</td></tr>';
            }
        }

        if ($rows === '') {
            $rows = '<tr class="none"><td colspan="5">No Records Found</td></tr>';
        }

        $successBox = $success
            ? '<div class="successbox"><strong><span class="title">Changes Saved Successfully!</span></strong><br>Your changes have been saved.</div>'
            : '';
        $token = $this->e($this->adminToken());
        $safeModuleLink = $this->e($moduleLink);

        return $successBox . '
<div class="tablebg">
<table id="nst_table" class="datatable filterable" width="100%" cellspacing="1" cellpadding="3" border="0">
<thead><tr><th>Name Server</th><th>IP</th><th>Server Hostname</th><th>Client Name</th><th>Organisation</th></tr></thead>
<tbody>' . $rows . '</tbody>
</table>
</div>
<script>
jQuery(function ($) {
    if ($.fn.dataTable) {
        $("#nst_table").dataTable();
    }
});
</script>
<style>
em { color: #777; }
.col-centered { float: none; margin: 0 auto; }
.nst-inline-form { display: inline; }
.nst-inline-form .btn { padding: 0 4px; }
</style>
<div class="col-md-8 col-centered">
<h2>Add Custom Entry</h2>
<p><em>Only add custom entries for servers that will not be added as WHMCS servers or customer services.</em></p>
<form method="post" id="add-edit-entry" action="' . $safeModuleLink . '" data-no-clear="false">
<input type="hidden" name="action" value="create">
<input type="hidden" name="token" value="' . $token . '">
<table class="form" width="100%" cellspacing="2" cellpadding="3" border="0"><tbody>
<tr><td class="fieldlabel" width="30%">Name Server:</td><td class="fieldarea" width="70%"><input name="nameserver" class="form-control" type="text" maxlength="253" placeholder="ns1.example.com" required></td></tr>
<tr><td class="fieldlabel" width="30%">IP</td><td class="fieldarea" width="70%"><input name="ip" class="form-control" type="text" maxlength="45" placeholder="192.0.2.1" required></td></tr>
<tr><td class="fieldlabel" width="30%">Server Hostname</td><td class="fieldarea" width="70%"><input name="server_hostname" class="form-control" type="text" maxlength="253" placeholder="server.example.com" required></td></tr>
<tr><td>&nbsp;</td><td><input type="submit" value="Add New" class="btn btn-primary"></td></tr>
</tbody></table>
</form>
</div>';
    }

    public function create($vars)
    {
        $this->requirePostAndCsrf();
        $nameServer = $this->postString('nameserver', 253);
        $ip = $this->postString('ip', 45);
        $hostname = $this->postString('server_hostname', 253);

        if (!$this->isHostname($nameServer) ||
            filter_var($ip, FILTER_VALIDATE_IP) === false ||
            !$this->isHostname($hostname)) {
            return $this->errorHtml('Please enter a valid nameserver, IP address, and server hostname.');
        }

        $now = date('Y-m-d H:i:s');
        $id = Capsule::table('mod_name_server_tracker')->insertGetId(array(
            'nameserver' => $nameServer,
            'ip' => $ip,
            'server_hostname' => $hostname,
            'created_at' => $now,
        ));

        if (!$id) {
            return $this->errorHtml('The entry could not be saved. Please try again.');
        }

        $this->redirectToModule($vars);
    }

    public function delete($vars)
    {
        $this->requirePostAndCsrf();
        $rawId = $this->postString('deleteid', 10);
        if (!ctype_digit($rawId) || (int) $rawId < 1) {
            return $this->errorHtml('Invalid entry identifier.');
        }

        $deleted = Capsule::table('mod_name_server_tracker')
            ->where('id', (int) $rawId)
            ->delete();

        if (!$deleted) {
            return $this->errorHtml('The entry could not be deleted. It may no longer exist.');
        }

        $this->redirectToModule($vars);
    }

    private function requirePostAndCsrf()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
            throw new \RuntimeException('Invalid request method.');
        }
        if (!function_exists('check_token')) {
            throw new \RuntimeException('WHMCS CSRF validation is unavailable.');
        }
        // WHMCS validates the submitted admin token and rejects invalid requests.
        check_token('WHMCS.admin.default');
    }

    private function postString($key, $maxLength)
    {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            throw new \RuntimeException('Invalid request parameter.');
        }
        $value = trim($_POST[$key]);
        if ($value === '' || strlen($value) > $maxLength || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new \RuntimeException('Invalid request parameter.');
        }
        return $value;
    }

    private function isHostname($value)
    {
        if (!is_string($value) || strlen($value) > 253 || $value === '') {
            return false;
        }
        $value = rtrim($value, '.');
        if ($value === '' || strpos($value, '.') === false) {
            return false;
        }
        foreach (explode('.', $value) as $label) {
            if (strlen($label) < 1 || strlen($label) > 63 ||
                !preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?$/', $label)) {
                return false;
            }
        }
        return true;
    }

    private function nameserverNumber($value)
    {
        if (preg_match('/^(?:ns|NS)(\d+)/', (string) $value, $matches)) {
            return (int) $matches[1];
        }
        return PHP_INT_MAX;
    }

    private function adminUrl($path)
    {
        $base = isset($GLOBALS['CONFIG']['SystemURL']) ? rtrim($GLOBALS['CONFIG']['SystemURL'], '/') : '';
        $adminPath = isset($GLOBALS['customadminpath']) ? trim($GLOBALS['customadminpath'], '/') : 'admin';
        return $base . '/' . $adminPath . '/' . ltrim($path, '/');
    }

    private function companyName()
    {
        return isset($GLOBALS['CONFIG']['CompanyName']) && is_string($GLOBALS['CONFIG']['CompanyName'])
            ? $GLOBALS['CONFIG']['CompanyName'] : 'Company';
    }

    private function adminToken()
    {
        if (function_exists('generate_token')) {
            return (string) generate_token('plain');
        }
        if (isset($GLOBALS['CONFIG']['Token']) && is_string($GLOBALS['CONFIG']['Token'])) {
            return $GLOBALS['CONFIG']['Token'];
        }
        return '';
    }

    private function redirectToModule($vars)
    {
        $moduleLink = isset($vars['modulelink']) && is_string($vars['modulelink'])
            ? $vars['modulelink'] : '';
        if ($moduleLink === '') {
            throw new \RuntimeException('Module URL is unavailable.');
        }
        $separator = (strpos($moduleLink, '?') === false) ? '?' : '&';
        header('Location: ' . $moduleLink . $separator . 'success=1');
        exit;
    }

    private function e($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function errorHtml($message)
    {
        return '<div class="errorbox"><strong>' . $this->e($message) . '</strong></div>';
    }
}
