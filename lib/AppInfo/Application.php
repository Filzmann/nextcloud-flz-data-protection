<?php

declare(strict_types=1);

namespace OCA\FlzDataProtection\AppInfo;

use OCA\FlzDataProtection\Capability\DataProtectionCapability;
use OCA\FlzDataProtection\Contract\OrganizationSnapshotSource;
use OCA\FlzDataProtection\Db\DataProtectionAdminAccessHistoryRepository;
use OCA\FlzDataProtection\Db\DataProtectionAdminAccessHistoryRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionExecutionProfileRepository;
use OCA\FlzDataProtection\Db\RetentionExecutionProfileRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionExecutionActivationRepository;
use OCA\FlzDataProtection\Db\RetentionExecutionActivationRepositoryInterface;
use OCA\FlzDataProtection\Db\RiskScopeAuthorizationRepository;
use OCA\FlzDataProtection\Db\RiskScopeAuthorizationRepositoryInterface;
use OCA\FlzDataProtection\Db\RetentionHoldRepository;
use OCA\FlzDataProtection\Db\RetentionHoldRepositoryInterface;
use OCA\FlzDataProtection\Listener\ScopeAuthorizationQueryListener;
use OCA\FlzDataProtection\Permission\DataProtectionPermissionProviderListener;
use OCA\FlzDataProtection\Privacy\DataProtectionPersonalDataProviderListener;
use OCA\FlzDataProtection\Privacy\DataProtectionProcessingMetadataProviderListener;
use OCA\FlzDataProtection\Privacy\AdminHistoryRetentionProviderListener;
use OCA\FlzDataProtection\Privacy\AdminHistoryRetentionExecutionProviderListener;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterRetentionProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\ScopeAuthorizationQueryEvent;
use OCA\FlzDataProtection\PublicApi\V2\RegisterRetentionExecutionProvidersEvent;
use OCA\FlzDataProtection\Service\FlzOrganizationSnapshotSource;
use OCA\FlzDataProtection\Service\DataProtectionPermissionChecker;
use OCA\FlzDataProtection\Service\DataProtectionAuthorizationService;
use OCA\FlzDataProtection\Service\RetentionExecutionActivationService;
use OCA\FlzDataProtection\Service\RetentionExecutionProfileStatus;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\DbTemporaryAdminAccessRepository;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\GroupTemporaryAdminAccessManagerPolicy;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessChecker;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManager;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessManagerPolicy;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessRepositoryInterface;
use OCA\FlzDataProtection\Vendor\Filzmann\Shared\AdminAccess\TemporaryAdminAccessService;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\IGroupManager;

final class Application extends App implements IBootstrap {
    public const APP_ID = 'flz_data_protection';

    public function __construct(array $urlParams = []) {
        require_once dirname(__DIR__, 2) . '/vendor/flz-shared/php/vendor/autoload.php';
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void {
        $context->registerEventListener(RegisterPersonalDataProvidersEvent::class, DataProtectionPersonalDataProviderListener::class);
        $context->registerEventListener(RegisterProcessingMetadataProvidersEvent::class, DataProtectionProcessingMetadataProviderListener::class);
        $context->registerEventListener(RegisterRetentionProvidersEvent::class, AdminHistoryRetentionProviderListener::class);
        $context->registerEventListener(RegisterRetentionExecutionProvidersEvent::class, AdminHistoryRetentionExecutionProviderListener::class);
        $context->registerEventListener(ScopeAuthorizationQueryEvent::class, ScopeAuthorizationQueryListener::class);
        $context->registerEventListener(RegisterPermissionProvidersEvent::class, DataProtectionPermissionProviderListener::class);
        $context->registerCapability(DataProtectionCapability::class);
        // App-lokaler Admin-Vollzugriff (ADR 0004) kommt aus dem Kategorie-A-Bundle
        // (flz_shared 0.4.0); Tabelle und Manager-Gruppe bleiben app-lokal konfiguriert.
        $context->registerService(DbTemporaryAdminAccessRepository::class, static fn($c): DbTemporaryAdminAccessRepository => new DbTemporaryAdminAccessRepository($c->get(IDBConnection::class), 'flz_dp_admin_access', $c->get(ILockingProvider::class)));
        $context->registerServiceAlias(TemporaryAdminAccessRepositoryInterface::class, DbTemporaryAdminAccessRepository::class);
        $context->registerService(GroupTemporaryAdminAccessManagerPolicy::class, static fn($c): GroupTemporaryAdminAccessManagerPolicy => new GroupTemporaryAdminAccessManagerPolicy($c->get(IGroupManager::class), 'Datenschutzbeauftragte'));
        $context->registerServiceAlias(TemporaryAdminAccessManagerPolicy::class, GroupTemporaryAdminAccessManagerPolicy::class);
        $context->registerServiceAlias(TemporaryAdminAccessChecker::class, TemporaryAdminAccessService::class);
        $context->registerServiceAlias(TemporaryAdminAccessManager::class, TemporaryAdminAccessService::class);
        // App-lokale Erweiterung um asOf-Historie und Retention-Abfragen auf flz_dp_admin_access.
        $context->registerService(DataProtectionAdminAccessHistoryRepository::class, static fn($c): DataProtectionAdminAccessHistoryRepository => new DataProtectionAdminAccessHistoryRepository($c->get(IDBConnection::class), $c->get(ILockingProvider::class)));
        $context->registerServiceAlias(DataProtectionAdminAccessHistoryRepositoryInterface::class, DataProtectionAdminAccessHistoryRepository::class);
        $context->registerServiceAlias(OrganizationSnapshotSource::class, FlzOrganizationSnapshotSource::class);
        $context->registerServiceAlias(DataProtectionPermissionChecker::class, DataProtectionAuthorizationService::class);
        $context->registerServiceAlias(RetentionExecutionProfileRepositoryInterface::class, RetentionExecutionProfileRepository::class);
        $context->registerServiceAlias(RetentionExecutionActivationRepositoryInterface::class, RetentionExecutionActivationRepository::class);
        $context->registerServiceAlias(RetentionExecutionProfileStatus::class, RetentionExecutionActivationService::class);
        $context->registerServiceAlias(RiskScopeAuthorizationRepositoryInterface::class, RiskScopeAuthorizationRepository::class);
        $context->registerServiceAlias(RetentionHoldRepositoryInterface::class, RetentionHoldRepository::class);
    }

    public function boot(IBootContext $context): void {
    }
}
