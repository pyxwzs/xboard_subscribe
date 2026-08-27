<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Protocols\General;
use App\Services\Plugin\HookManager;
use App\Services\ServerService;
use App\Services\UserService;
use App\Utils\Helper;
use Illuminate\Http\Request;

class SubscribeController extends Controller
{
    /**
     * Protocol prefix mapping for server names
     */
    private const PROTOCOL_PREFIXES = [
        'hysteria' => [
            1 => '[Hy]',
            2 => '[Hy2]'
        ],
        'vless' => '[vless]',
        'shadowsocks' => '[ss]',
        'vmess' => '[vmess]',
        'trojan' => '[trojan]',
        'tuic' => '[tuic]',
        'socks' => '[socks]',
        'anytls' => '[anytls]'
    ];


    public function subscribe(Request $request)
    {
        HookManager::call('client.subscribe.before');
        $request->validate([
            'types' => ['nullable', 'string'],
            'filter' => ['nullable', 'string'],
            'flag' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        $userService = new UserService();

        if (!$userService->isAvailable($user)) {
            HookManager::call('client.subscribe.unavailable');
            return response('', 403, ['Content-Type' => 'text/plain']);
        }

        return $this->doSubscribe($request, $user);
    }

    public function doSubscribe(Request $request, $user, $servers = null)
    {
        if ($servers === null) {
            $servers = ServerService::getAvailableServers($user);
            $servers = HookManager::filter('client.subscribe.servers', $servers, $user, $request);
        }

        $clientInfo = $this->getClientInfo($request);

        $requestedTypes = $this->parseRequestedTypes($request->input('types'));
        $filterKeywords = $this->parseFilterKeywords($request->input('filter'));

        $protocolClassName = app('protocols.manager')->matchProtocolClassName($clientInfo['flag'])
            ?? General::class;

        $serversFiltered = $this->filterServers(
            servers: $servers,
            allowedTypes: $requestedTypes,
            filterKeywords: $filterKeywords
        );

        $this->setSubscribeInfoToServers($serversFiltered, $user, count($servers) - count($serversFiltered));
        $serversFiltered = $this->replacePlaceholdersInServerNames($serversFiltered, $user);
        $serversFiltered = $this->addPrefixToServerName($serversFiltered);

        // Instantiate the protocol class with filtered servers and client info
        $protocolInstance = app()->make($protocolClassName, [
            'user' => $user,
            'servers' => $serversFiltered,
            'clientName' => $clientInfo['name'] ?? null,
            'clientVersion' => $clientInfo['version'] ?? null
        ]);

        return $protocolInstance->handle();
    }

    /**
     * Parses the input string for requested server types.
     */
    private function parseRequestedTypes(?string $typeInputString): array
    {
        if (blank($typeInputString) || $typeInputString === 'all') {
            return Server::VALID_TYPES;
        }

        $requested = collect(preg_split('/[|,｜]+/', $typeInputString))
            ->map(fn($type) => trim($type))
            ->filter() // Remove empty strings that might result from multiple delimiters
            ->all();

        return array_values(array_intersect($requested, Server::VALID_TYPES));
    }

    /**
     * Parses the input string for filter keywords.
     */
    private function parseFilterKeywords(?string $filterInputString): ?array
    {
        if (blank($filterInputString) || mb_strlen($filterInputString) > 20) {
            return null;
        }

        return collect(preg_split('/[|,｜]+/', $filterInputString))
            ->map(fn($keyword) => trim($keyword))
            ->filter() // Remove empty strings
            ->all();
    }

    /**
     * Filters servers based on allowed types and keywords.
     */
    private function filterServers(array $servers, array $allowedTypes, ?array $filterKeywords): array
    {
        return collect($servers)->filter(function ($server) use ($allowedTypes, $filterKeywords) {
            // Condition 1: Server type must be in the list of allowed types
            if ($allowedTypes && !in_array($server['type'], $allowedTypes)) {
                return false; // Filter out (don't keep)
            }

            // Condition 2: If filterKeywords are provided, at least one keyword must match
            if (!empty($filterKeywords)) { // Check if $filterKeywords is not empty
                $keywordMatch = collect($filterKeywords)->contains(function ($keyword) use ($server) {
                    return stripos($server['name'], $keyword) !== false
                        || in_array($keyword, $server['tags'] ?? []);
                });
                if (!$keywordMatch) {
                    return false; // Filter out if no keywords match
                }
            }
            // Keep the server if its type is allowed AND (no filter keywords OR at least one keyword matched)
            return true;
        })->values()->all();
    }

    private function getClientInfo(Request $request): array
    {
        $flag = strtolower($request->input('flag') ?? $request->header('User-Agent', ''));

        $clientName = null;
        $clientVersion = null;

        if (preg_match('/([a-zA-Z0-9\-_]+)[\/\s]+(v?[0-9]+(?:\.[0-9]+){0,2})/', $flag, $matches)) {
            $potentialName = strtolower($matches[1]);
            $clientVersion = preg_replace('/^v/', '', $matches[2]);

            if (in_array($potentialName, app('protocols.flags'))) {
                $clientName = $potentialName;
            }
        }

        if (!$clientName) {
            $flags = collect(app('protocols.flags'))->sortByDesc(fn($f) => strlen($f))->values()->all();
            foreach ($flags as $name) {
                if (stripos($flag, $name) !== false) {
                    $clientName = $name;
                    if (!$clientVersion) {
                        $pattern = '/' . preg_quote($name, '/') . '[\/\s]+(v?[0-9]+(?:\.[0-9]+){0,2})/i';
                        if (preg_match($pattern, $flag, $vMatches)) {
                            $clientVersion = preg_replace('/^v/', '', $vMatches[1]);
                        }
                    }
                    break;
                }
            }
        }

        if (!$clientVersion) {
            if (preg_match('/\/v?(\d+(?:\.\d+){0,2})/', $flag, $matches)) {
                $clientVersion = $matches[1];
            }
        }

        return [
            'flag' => $flag,
            'name' => $clientName,
            'version' => $clientVersion
        ];
    }

    private function setSubscribeInfoToServers(&$servers, $user, $rejectServerCount = 0)
    {
        if (!isset($servers[0]))
            return;
        if ($rejectServerCount > 0) {
            array_unshift($servers, array_merge($servers[0], [
                'name' => "过滤掉{$rejectServerCount}条线路",
            ]));
        }
        if (!(int) admin_setting('show_info_to_server_enable', 0))
            return;
        
        $useTraffic = $user['u'] + $user['d'];
        $totalTraffic = $user['transfer_enable'];
        $remainingTraffic = Helper::trafficConvert($totalTraffic - $useTraffic);
        $expiredDate = $user['expired_at'] ? date('Y-m-d', $user['expired_at']) : __('长期有效');
        $userService = new UserService();
        $resetDay = $userService->getResetDay($user);
        
        // 获取主网站网址
        $appUrl = admin_setting('app_url', '');
        $appUrlDisplay = $appUrl ? parse_url($appUrl, PHP_URL_HOST) : '';
        if (!$appUrlDisplay && $appUrl) {
            $appUrlDisplay = $appUrl;
        }
        
        // 创建基础服务器结构（使用第一个服务器的结构作为模板）
        $baseServer = $servers[0];
        
        // 创建信息节点的通用方法
        $createInfoNode = function($name, $baseServer) {
            // 使用 VMESS 类型，因为它在 General 协议中支持，且 Clash 也支持
            // 确保 protocol_settings 有完整的结构
            $protocolSettings = data_get($baseServer, 'protocol_settings', []);
            $protocolSettings['network'] = 'tcp';
            $protocolSettings['tls'] = false;
            
            return array_merge($baseServer, [
                'name' => $name,
                'type' => Server::TYPE_VMESS,
                'host' => '127.0.0.1',
                'port' => 0,
                'password' => '00000000-0000-0000-0000-000000000000', // 无效的 UUID，确保无法连接
                'protocol_settings' => $protocolSettings,
            ]);
        };
        
        // 添加主网站网址信息节点
        if ($appUrlDisplay) {
            array_unshift($servers, $createInfoNode("主网站：{$appUrlDisplay}", $baseServer));
        }
        
        // 添加订阅到期时间信息节点
        array_unshift($servers, $createInfoNode("订阅到期：{$expiredDate}", $baseServer));
        
        // 添加流量剩余信息节点
        array_unshift($servers, $createInfoNode("剩余流量：{$remainingTraffic}", $baseServer));
        
        // 添加重置天数信息节点（如果有）
        if ($resetDay) {
            array_unshift($servers, $createInfoNode("距离下次重置剩余：{$resetDay} 天", $baseServer));
        }
    }

    /**
     * 替换节点名称中的占位符
     * 
     * 支持的占位符：
     * {app_url} - 主网站网址（域名部分）
     * {订阅到期时间} 或 {expired_at} - 订阅到期时间（格式：YYYY-MM-DD 或 "长期有效"）
     * {剩余流量} 或 {remaining_traffic} - 剩余流量（自动格式化：GB/MB）
     * {下次重置时间} 或 {reset_day} - 距离下次重置剩余天数（格式：X 天，如果没有则显示空）
     * {已用流量} 或 {used_traffic} - 已用流量（自动格式化）
     * {总流量} 或 {total_traffic} - 总流量（自动格式化）
     */
    private function replacePlaceholdersInServerNames(array $servers, $user): array
    {
        // 准备替换数据
        $appUrl = admin_setting('app_url', '');
        $appUrlDisplay = $appUrl ? parse_url($appUrl, PHP_URL_HOST) : '';
        if (!$appUrlDisplay && $appUrl) {
            $appUrlDisplay = $appUrl;
        }
        
        $useTraffic = $user['u'] + $user['d'];
        $totalTraffic = $user['transfer_enable'];
        $remainingTraffic = Helper::trafficConvert($totalTraffic - $useTraffic);
        $usedTraffic = Helper::trafficConvert($useTraffic);
        $totalTrafficFormatted = Helper::trafficConvert($totalTraffic);
        // 到期时间格式：24年01月12日（两位年份，带前导零）
        $expiredDate = $user['expired_at'] ? date('y年m月d日', $user['expired_at']) : __('长期有效');
        
        // 获取下次重置日期（两位年份，带前导零）
        $userService = new UserService();
        $trafficResetService = app(\App\Services\TrafficResetService::class);
        $nextResetTime = $trafficResetService->calculateNextResetTime($user);
        $resetDateText = $nextResetTime ? date('y年m月d日', $nextResetTime->timestamp) : '';
        
        // 保留天数格式（兼容旧占位符）
        $resetDay = $userService->getResetDay($user);
        $resetDayText = $resetDay ? "{$resetDay} 天后" : '';
        
        // 定义占位符映射（确保所有值都是字符串）
        // 每个功能只保留一个中文和一个英文占位符
        $placeholders = [
            // 主网站
            '{app_url}' => $appUrlDisplay ? "主网站：{$appUrlDisplay}" : '',
            '{主网站}' => $appUrlDisplay ? "主网站：{$appUrlDisplay}" : '',
            
            // 订阅到期时间（格式：24年01月05日）
            '{expired_at}' => "订阅到期：{$expiredDate}",
            '{订阅到期}' => "订阅到期：{$expiredDate}",
            
            // 剩余流量
            '{remaining_traffic}' => "剩余流量：{$remainingTraffic}",
            '{剩余流量}' => "剩余流量：{$remainingTraffic}",
            
            // 已用流量
            '{used_traffic}' => "已用流量：{$usedTraffic}",
            '{已用流量}' => "已用流量：{$usedTraffic}",
            
            // 总流量
            '{total_traffic}' => "总流量：{$totalTrafficFormatted}",
            '{总流量}' => "总流量：{$totalTrafficFormatted}",
            
            // 下次重置时间（显示剩余天数）
            '{reset_day}' => $resetDayText ? "下次重置：{$resetDayText}" : '',
            '{下次重置}' => $resetDayText ? "下次重置：{$resetDayText}" : '',
        ];
        
        // 替换所有节点名称中的占位符
        return collect($servers)
            ->map(function (array $server) use ($placeholders): array {
                $serverName = $server['name'] ?? '';
                foreach ($placeholders as $placeholder => $value) {
                    $serverName = str_replace($placeholder, $value, $serverName);
                }
                $server['name'] = $serverName;
                return $server;
            })
            ->all();
    }

    private function addPrefixToServerName(array $servers): array
    {
        if (!admin_setting('show_protocol_to_server_enable', false)) {
            return $servers;
        }
        return collect($servers)
            ->map(function (array $server): array {
                $server['name'] = $this->getPrefixedServerName($server);
                return $server;
            })
            ->all();
    }

    private function getPrefixedServerName(array $server): string
    {
        $type = $server['type'] ?? '';
        if (!isset(self::PROTOCOL_PREFIXES[$type])) {
            return $server['name'] ?? '';
        }
        $prefix = is_array(self::PROTOCOL_PREFIXES[$type])
            ? self::PROTOCOL_PREFIXES[$type][$server['protocol_settings']['version'] ?? 1] ?? ''
            : self::PROTOCOL_PREFIXES[$type];
        return $prefix . ($server['name'] ?? '');
    }
}
