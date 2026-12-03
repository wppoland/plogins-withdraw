<?php

declare(strict_types=1);

namespace Withdraw;

defined('ABSPATH') || exit;

use Withdraw\Admin\OrderConsentPanel;
use Withdraw\Admin\OrderColumn;
use Withdraw\Admin\RequestsAdmin;
use Withdraw\Admin\Settings;
use Withdraw\Frontend\MyAccount;
use Withdraw\Frontend\RequestStatus;
use Withdraw\Frontend\WithdrawLink;
use Withdraw\Service\AccessLink;
use Withdraw\Service\AcknowledgementPdf;
use Withdraw\Service\DigitalConsentService;
use Withdraw\Service\EmailService;
use Withdraw\Service\OrderStatus;
use Withdraw\Service\ProductExclusion;
use Withdraw\Service\RequestRepository;
use Withdraw\Service\WithdrawalService;

/**
 * Bind services into the container. Migrator is resolved directly by Plugin.
 *
 * @return callable(Container): void
 */
return static function (Container $c): void {
    $c->singleton(Migrator::class, static fn (): Migrator => new Migrator());
    $c->singleton(RequestRepository::class, static fn (): RequestRepository => new RequestRepository());
    // Registers no hooks of its own, so it is not listed in config/hooks.php.
    $c->singleton(AccessLink::class, static fn (): AccessLink => new AccessLink());

    $c->singleton(DigitalConsentService::class, static fn (): DigitalConsentService => new DigitalConsentService());
    $c->singleton(EmailService::class, static fn (): EmailService => new EmailService());
    $c->singleton(ProductExclusion::class, static fn (): ProductExclusion => new ProductExclusion());

    $c->singleton(AcknowledgementPdf::class, static fn (): AcknowledgementPdf => new AcknowledgementPdf());
    $c->singleton(RequestStatus::class, static fn (Container $c): RequestStatus => new RequestStatus(
        $c->get(RequestRepository::class),
        $c->get(AccessLink::class),
        $c->get(AcknowledgementPdf::class),
    ));

    $c->singleton(WithdrawalService::class, static fn (Container $c): WithdrawalService => new WithdrawalService(
        $c->get(RequestRepository::class),
        $c->get(AccessLink::class),
        $c->get(DigitalConsentService::class),
        $c->get(ProductExclusion::class),
        $c->get(RequestStatus::class),
    ));
    $c->singleton(MyAccount::class, static fn (Container $c): MyAccount => new MyAccount(
        $c->get(RequestRepository::class),
        $c->get(WithdrawalService::class),
        $c->get(RequestStatus::class),
    ));
    $c->singleton(WithdrawLink::class, static fn (): WithdrawLink => new WithdrawLink());
    $c->singleton(OrderStatus::class, static fn (Container $c): OrderStatus => new OrderStatus($c->get(RequestRepository::class)));
    $c->singleton(\Withdraw\Service\WithdrawPrivacyService::class, static fn (Container $c): \Withdraw\Service\WithdrawPrivacyService => new \Withdraw\Service\WithdrawPrivacyService(
        $c->get(RequestRepository::class),
    ));

    if (is_admin()) {
        $c->singleton(Settings::class, static fn (): Settings => new Settings());
        $c->singleton(RequestsAdmin::class, static fn (Container $c): RequestsAdmin => new RequestsAdmin(
            $c->get(RequestRepository::class),
            $c->get(WithdrawalService::class),
        ));
        $c->singleton(OrderColumn::class, static fn (Container $c): OrderColumn => new OrderColumn(
            $c->get(RequestRepository::class),
        ));
        $c->singleton(OrderConsentPanel::class, static fn (Container $c): OrderConsentPanel => new OrderConsentPanel(
            $c->get(DigitalConsentService::class),
        ));
    }
};
