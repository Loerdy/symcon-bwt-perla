<?php

declare(strict_types=1);

class BWTPerla extends IPSModuleStrict
{
    private const STATUS_CONFIGURATION_INVALID = 201;
    private const STATUS_UNREACHABLE = 202;
    private const STATUS_LOGIN_FAILED = 203;
    private const STATUS_INVALID_RESPONSE = 204;

    private const API_PORT = 8080;
    private const API_USER = 'user';
    private const TIMER_UPDATE = 'Update';
    private const TIMER_INITIAL = 'InitialUpdate';
    private const BUFFER_STATE = 'State';
    private const HISTORY_INTERVAL = 900;

    // Ident => [caption, variable type, profile or presentation]
    private const VARIABLES = [
        'CurrentFlow'       => ['Current flow rate', VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' l/h']],
        'TreatedToday'      => ['Treated water today', VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' l']],
        'WaterTotal'        => ['Total water since setup', VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' l']],
        'SaltLevel'         => ['Salt level', VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' %', 'MIN' => 0, 'MAX' => 100]],
        'SaltDays'          => ['Salt remaining days', VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' d']],
        'RegenerationCount' => ['Number of regenerations', VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION]],
        'Alert'             => ['Alert', VARIABLETYPE_BOOLEAN, '~Alert'],
        'Messages'          => ['Device messages', VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION]]
    ];

    // Message IDs reported in ActiveErrorIDs.
    private const MESSAGES = [
        1  => 'Valve motor 1 faulty',
        2  => 'Valve motor 2 faulty',
        3  => 'Blending motor faulty',
        5  => 'Salt is running low',
        8  => 'Overcurrent at motor 1',
        9  => 'Overcurrent at motor 2',
        10 => 'Overcurrent at motor 3',
        12 => 'Overcurrent at solenoid valve',
        13 => 'Leak protection: volume limit exceeded',
        14 => 'Leak protection: floor sensor triggered',
        15 => 'Constant water flow detected',
        16 => 'Water pressure too low',
        21 => 'Piston position unknown',
        22 => 'Electronics fault',
        25 => 'Brine volume not reached',
        26 => 'Leak protection: wireless sensor triggered',
        27 => 'Salt is empty',
        31 => 'Cleaning due',
        32 => 'Routine maintenance due',
        33 => 'Inspection due',
        34 => 'Expert maintenance due',
        35 => 'Minerals are running low',
        36 => 'Minerals are empty',
        43 => 'Overcurrent at valve 1',
        44 => 'Overcurrent at valve 2',
        45 => 'Overcurrent at dosing pump',
        46 => 'Overcurrent at ball valve',
        54 => 'Water meter is not counting',
        55 => 'Regeneration disturbed',
        56 => 'Circuit board 1.0 not initialized',
        57 => 'Circuit board 1.1 not initialized',
        58 => 'Position of motor 1 incorrect',
        59 => 'Position of motor 2 incorrect',
        61 => 'Conductivity too high',
        62 => 'Conductivity limit 1 reached',
        63 => 'Conductivity limit 2 reached',
        64 => 'Conductivity limit of water reached',
        65 => 'Softening out of function',
        66 => 'Temperature sensor disconnected',
        67 => 'Temperature too high',
        68 => 'Ball valve does not respond',
        74 => 'Change or flush the filter',
        75 => 'Brine not saturated',
        88 => 'Dosing pump faulty'
    ];

    public function Create(): void
    {
        parent::Create();

        $this->RegisterPropertyBoolean('Active', true);
        $this->RegisterPropertyString('Host', '');
        $this->RegisterPropertyString('Password', '');
        $this->RegisterPropertyInteger('UpdateInterval', 60);
        $this->RegisterPropertyBoolean('ShowHistory', true);
        foreach (array_keys(self::VARIABLES) as $ident) {
            $this->RegisterPropertyBoolean('Var' . $ident, false);
        }

        $this->RegisterTimer(self::TIMER_UPDATE, 0, 'BWTP_Update(' . $this->InstanceID . ');');
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        // The same HTML is also used for the maximized tile (IP-Symcon 9.1 or later).
        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN);
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        $this->SetTimerInterval(self::TIMER_UPDATE, 0);

        $position = 0;
        foreach (self::VARIABLES as $ident => [$caption, $type, $presentation]) {
            $position += 10;
            $this->MaintainVariable($ident, $this->Translate($caption), $type, $presentation, $position, $this->ReadPropertyBoolean('Var' . $ident));
        }

        // IPS_KERNELSTARTED calls ApplyChanges again.
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            return;
        }

        $host = trim($this->ReadPropertyString('Host'));
        $this->SetSummary($host);

        if (!$this->ReadPropertyBoolean('Active') || $host === '') {
            $this->SetStatus(IS_INACTIVE);
            $this->sendTile();
            return;
        }

        $interval = $this->ReadPropertyInteger('UpdateInterval');
        if (!$this->isValidHost($host) || $interval < 30 || $interval > 3600) {
            $this->SetStatus(self::STATUS_CONFIGURATION_INVALID);
            $this->sendTile();
            return;
        }

        $this->SetStatus(IS_ACTIVE);
        $this->SetTimerInterval(self::TIMER_UPDATE, $interval * 1000);
        // The first request runs in its own thread so that ApplyChanges does not wait for the device.
        $this->RegisterOnceTimer(self::TIMER_INITIAL, 'BWTP_Update(' . $this->InstanceID . ');');
        $this->sendTile();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
        }
    }

    public function GetVisualizationTile(): string
    {
        $html = file_get_contents(__DIR__ . '/module.html');
        if ($html === false) {
            return '';
        }

        // JSON_HEX_TAG prevents device texts from closing the script element.
        return $html . '<script>handleMessage(' . json_encode($this->getTileData(), JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) . ');</script>';
    }

    public function Update(): bool
    {
        if (in_array($this->GetStatus(), [IS_INACTIVE, self::STATUS_CONFIGURATION_INVALID], true)) {
            return false;
        }

        $semaphore = 'BWTPerla_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($semaphore, 1000)) {
            $this->SendDebug('Update', 'Skipped: another update is still running.', 0);
            return false;
        }

        try {
            $host = trim($this->ReadPropertyString('Host'));
            $state = $this->readState();
            if (($state['host'] ?? '') !== $host) {
                // Never show values of a previously configured device.
                $state = ['host' => $host];
                $this->SetBuffer(self::BUFFER_STATE, json_encode($state, JSON_THROW_ON_ERROR));
            }

            try {
                $state['data'] = $this->normalize($this->request($host, 'GetCurrentData'));
                $state['updated'] = time();
            } catch (RuntimeException $exception) {
                $this->reportFailure($exception);
                $this->sendTile();
                return false;
            }

            $this->updateHistory($host, $state);
            $this->SetBuffer(self::BUFFER_STATE, json_encode($state, JSON_THROW_ON_ERROR));
        } finally {
            IPS_SemaphoreLeave($semaphore);
        }

        if ($this->GetStatus() !== IS_ACTIVE) {
            $this->SetStatus(IS_ACTIVE);
            $this->LogMessage($this->Translate('The device is available again.'), KL_NOTIFY);
        }
        $this->updateVariables($state['data']);
        $this->sendTile();

        return true;
    }

    private function updateHistory(string $host, array &$state): void
    {
        if (!$this->ReadPropertyBoolean('ShowHistory')) {
            unset($state['history'], $state['historyTime']);
            return;
        }

        $now = time();
        $last = $state['historyTime'] ?? 0;
        $sameDay = date('Y-m-d', $last) === date('Y-m-d', $now);
        if ($sameDay && $now - $last < self::HISTORY_INTERVAL) {
            return;
        }

        $state['historyTime'] = $now;
        if (!$sameDay) {
            unset($state['history']);
        }

        try {
            $state['history'] = [
                'day'   => $this->readSeries($this->request($host, 'GetDailyData'), $this->dayKeys()),
                'month' => $this->readSeries($this->request($host, 'GetMonthlyData'), $this->numberedKeys('Day', (int) date('t', $now))),
                'year'  => $this->readSeries($this->request($host, 'GetYearlyData'), $this->numberedKeys('Month', 12))
            ];
        } catch (RuntimeException $exception) {
            // The chart is an extra: current values stay valid and the next attempt follows after HISTORY_INTERVAL.
            $this->SendDebug('History', $exception->getMessage(), 0);
        }
    }

    private function dayKeys(): array
    {
        $keys = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $keys[] = sprintf('%02d00_%02d29_l', $hour, $hour);
            $keys[] = sprintf('%02d30_%02d59_l', $hour, $hour);
        }
        return $keys;
    }

    private function numberedKeys(string $prefix, int $count): array
    {
        return array_map(static fn (int $number): string => sprintf('%s%02d_l', $prefix, $number), range(1, $count));
    }

    private function readSeries(array $response, array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            if (!isset($response[$key]) || !is_numeric($response[$key])) {
                throw new RuntimeException('Missing value in history: ' . $key, self::STATUS_INVALID_RESPONSE);
            }
            $values[] = max(0, (int) $response[$key]);
        }
        return $values;
    }

    private function request(string $host, string $command): array
    {
        $curl = curl_init('http://' . $host . ':' . self::API_PORT . '/api/' . $command);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_USERNAME       => self::API_USER,
            CURLOPT_PASSWORD       => $this->ReadPropertyString('Password')
        ]);
        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if (!is_string($body)) {
            throw new RuntimeException($command . ': ' . curl_error($curl), self::STATUS_UNREACHABLE);
        }
        $this->SendDebug($command, 'HTTP ' . $code . ': ' . $body, 0);
        if ($code === 401 || $code === 403) {
            throw new RuntimeException($command . ': HTTP ' . $code, self::STATUS_LOGIN_FAILED);
        }
        if ($code !== 200) {
            throw new RuntimeException($command . ': HTTP ' . $code, self::STATUS_INVALID_RESPONSE);
        }

        $response = json_decode($body, true);
        if (!is_array($response)) {
            throw new RuntimeException($command . ': invalid JSON', self::STATUS_INVALID_RESPONSE);
        }
        return $response;
    }

    private function normalize(array $raw): array
    {
        foreach (['RegenerativLevel', 'CurrentFlowrate_l_h', 'ShowError'] as $key) {
            if (!isset($raw[$key]) || !is_numeric($raw[$key])) {
                throw new RuntimeException('GetCurrentData: missing value ' . $key, self::STATUS_INVALID_RESPONSE);
            }
        }

        $int = static fn (string $key): ?int => isset($raw[$key]) && is_numeric($raw[$key]) ? (int) $raw[$key] : null;

        $messages = [];
        foreach (explode(',', (string) ($raw['ActiveErrorIDs'] ?? '')) as $id) {
            $id = trim($id);
            if ($id !== '' && $id !== '0') {
                $messages[] = $id;
            }
        }

        $hardnessIn = $int('HardnessIN_dH');
        $columns = [];
        foreach ([1, 2] as $number) {
            $capacity = $int('CapacityColumn' . $number . '_ml_dH');
            // The device reports -1 for a column that does not exist.
            if ($capacity === null || $capacity < 0) {
                continue;
            }
            $columns[] = [
                // ml*dH divided by the input hardness gives the treatable volume.
                'remaining'        => $hardnessIn > 0 ? (int) round($capacity / $hardnessIn / 1000) : null,
                'lastRegeneration' => $this->parseDate($raw['LastRegenerationColumn' . $number] ?? null)
            ];
        }

        return [
            'severity'          => $int('ShowError'),
            'messages'          => $messages,
            'outOfService'      => ($int('OutOfService') ?? 0) !== 0,
            'flow'              => $int('CurrentFlowrate_l_h'),
            'saltLevel'         => max(0, min(100, $int('RegenerativLevel'))),
            'saltDays'          => $int('RegenerativRemainingDays'),
            'hardnessIn'        => $hardnessIn,
            'hardnessOut'       => $int('HardnessOUT_dH'),
            'today'             => $int('WaterTreatedCurrentDay_l'),
            'month'             => $int('WaterTreatedCurrentMonth_l'),
            'year'              => $int('WaterTreatedCurrentYear_l'),
            'total'             => $int('BlendedWaterSinceSetup_l'),
            'regenerationCount' => $int('RegenerationCountSinceSetup'),
            'saltTotal'         => $int('RegenerativSinceSetup_g'),
            'columns'           => $columns,
            'serviceCustomer'   => $this->parseDate($raw['LastServiceCustomer'] ?? null),
            // The API spells this field "Technican".
            'serviceExpert'     => $this->parseDate($raw['LastServiceTechnican'] ?? null),
            // -1 or 0: off, 1: on, larger values: start time
            'holiday'           => max(0, $int('HolidayModeStartTime') ?? 0),
            'firmware'          => (string) ($raw['FirmwareVersion'] ?? '')
        ];
    }

    private function parseDate(mixed $value): ?int
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
        // The device uses 1970-01-01 for "never".
        return $date !== false && (int) $date->format('Y') >= 2000 ? $date->getTimestamp() : null;
    }

    private function updateVariables(array $data): void
    {
        $values = [
            'CurrentFlow'       => $data['flow'],
            'TreatedToday'      => $data['today'],
            'WaterTotal'        => $data['total'],
            'SaltLevel'         => $data['saltLevel'],
            'SaltDays'          => $data['saltDays'],
            'RegenerationCount' => $data['regenerationCount'],
            'Alert'             => $data['severity'] > 0 || $data['messages'] !== [],
            'Messages'          => implode(', ', $this->translateMessages($data['messages']))
        ];
        foreach ($values as $ident => $value) {
            if ($value !== null && $this->ReadPropertyBoolean('Var' . $ident) && $this->GetValue($ident) !== $value) {
                $this->SetValue($ident, $value);
            }
        }
    }

    private function translateMessages(array $ids): array
    {
        return array_map(function (string $id): string {
            $text = ctype_digit($id) ? (self::MESSAGES[(int) $id] ?? null) : null;
            return $text !== null ? $this->Translate($text) : sprintf($this->Translate('Unknown message (ID %s)'), $id);
        }, $ids);
    }

    private function reportFailure(RuntimeException $exception): void
    {
        $this->SendDebug('Update', $exception->getMessage(), 0);
        // Log only when the state changes, not on every poll.
        if ($this->GetStatus() !== $exception->getCode()) {
            $this->SetStatus($exception->getCode());
            $this->LogMessage($exception->getMessage(), KL_WARNING);
        }
    }

    private function getTileData(): array
    {
        $state = $this->readState();
        $data = $state['data'] ?? null;
        if (is_array($data)) {
            $data['messages'] = $this->translateMessages($data['messages']);
        }

        return [
            'status'  => $this->GetStatus(),
            'updated' => $state['updated'] ?? null,
            'data'    => $data,
            'history' => $state['history'] ?? null
        ];
    }

    private function sendTile(): void
    {
        $this->UpdateVisualizationValue(json_encode($this->getTileData(), JSON_INVALID_UTF8_SUBSTITUTE));
    }

    // The buffer lives in RAM only, so polling does not wear the flash memory of a SymBox.
    private function readState(): array
    {
        $state = json_decode($this->GetBuffer(self::BUFFER_STATE), true);
        return is_array($state) ? $state : [];
    }

    private function isValidHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }
}
