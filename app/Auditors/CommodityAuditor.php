<?php

namespace App\Auditors;

use App\CommodityChangeLog;
use Illuminate\Support\Facades\Config;
use OwenIt\Auditing\Auditor;
use OwenIt\Auditing\Contracts\Audit;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\AuditDriver;
use OwenIt\Auditing\Contracts\Resolver;
use OwenIt\Auditing\Resolvers\IpAddressResolver;
use OwenIt\Auditing\Resolvers\UserAgentResolver;
use OwenIt\Auditing\Contracts\UserResolver;
use OwenIt\Auditing\Exceptions\AuditingException;

class CommodityAuditor extends Auditor implements AuditDriver
{
    /**
     * Perform an audit.
     *
     * @param \OwenIt\Auditing\Contracts\Auditable $model
     *
     * @return \OwenIt\Auditing\Contracts\Audit
     */
    public function audit(Auditable $model): Audit
    {
        // 获取模型的变更数据
        /** @var \App\Commodity $model */
        $oldData = $model->getOriginal();
        $newData = $model->getAttributes();

        // 进行自定义处理，例如判断和构造额外的数据
        $changeDetails = [];

        // 需要记录的字段
        $logFields = [
            'SKU',
            'barCode',
            'declareValue',
            'weight',
            'length',
            'width',
            'height',
        ];

        foreach ($newData as $key => $value) {
            if (!empty($oldData[$key]) && $value != $oldData[$key] && in_array($key, $logFields)) {
                $changeDetails['old_' . $key] = $oldData[$key];
                $changeDetails['new_' . $key] = $value;
            }
        }

        if (!empty($changeDetails)) {
            $user = $this->resolveUser();
            $changeDetails = array_merge($changeDetails, [
                'commodity_id'  => $model->id,
                'user_id'       => $user ? $user->getAuthIdentifier() : null,
                'user_type'     => $user ? $user->getMorphClass() : null,
                'url'           => $this->resolveUrl($model),
                'ip_address'    => $this->resolveIpAddress($model),
                'user_agent'    => $this->resolveUserAgent($model),
            ]);

            // 构造新数据并存储到 commodity_change_log 表中
            $changeLog = new CommodityChangeLog($changeDetails);
            $changeLog->save();
        }

        // 调用父类的 audit 方法记录默认审计日志
        return parent::audit($model);
    }

    /**
     * Remove older audits that go over the threshold.
     *
     * @param \OwenIt\Auditing\Contracts\Auditable $model
     *
     * @return bool
     */
    public function prune(Auditable $model): bool
    {
        return parent::prune($model);
    }

    /**
     * Resolve the User.
     *
     * @return mixed|null
     * @throws AuditingException
     *
     */
    protected function resolveUser()
    {
        $userResolver = Config::get('audit.user.resolver');

        if (is_subclass_of($userResolver, UserResolver::class)) {
            return call_user_func([$userResolver, 'resolve']);
        }

        throw new AuditingException('Invalid UserResolver implementation');
    }

    /**
     * Resolve the URL.
     *
     * @return string
     * @throws AuditingException
     *
     */
    protected function resolveUrl(Auditable $model): string
    {
        $urlResolver = Config::get('audit.resolvers.url');

        if (class_exists($urlResolver) && (is_subclass_of($urlResolver, Resolver::class) || $urlResolver === Resolver::class)) {
            return call_user_func([$urlResolver, 'resolve'], $model);
        }

        throw new AuditingException('Invalid UrlResolver implementation');
    }

    /**
     * Resolve the IP Address.
     *
     * @return string
     * @throws AuditingException
     *
     */
    protected function resolveIpAddress(Auditable $model): string
    {
        $ipAddressResolver = Config::get('audit.resolvers.ip_address');

        if (class_exists($ipAddressResolver) && (is_subclass_of($ipAddressResolver, IpAddressResolver::class) || $ipAddressResolver === IpAddressResolver::class)) {
            return call_user_func([$ipAddressResolver, 'resolve'], $model);
        }

        throw new AuditingException('Invalid IpAddressResolver implementation');
    }

    /**
     * Resolve the User Agent.
     *
     * @return string|null
     * @throws AuditingException
     *
     */
    protected function resolveUserAgent(Auditable $model)
    {
        $userAgentResolver = Config::get('audit.resolvers.user_agent');

        if (class_exists($userAgentResolver) && (is_subclass_of($userAgentResolver, UserAgentResolver::class) || $userAgentResolver === UserAgentResolver::class)) {
            return call_user_func([$userAgentResolver, 'resolve'], $model);
        }

        throw new AuditingException('Invalid UserAgentResolver implementation');
    }
}
