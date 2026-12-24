<?php

/**
 * The parts of WHMCS Usage Billing that the module uses, as
 * https://developers.whmcs.com/provisioning-modules/usage-metrics/ shows them.
 */

namespace WHMCS\UsageBilling\Contracts\Metrics {
    interface MetricInterface
    {
        const TYPE_SNAPSHOT = 'snapshot';
    }

    interface ProviderInterface
    {
        public function metrics();
        public function usage();
        public function tenantUsage($tenant);
    }
}

namespace WHMCS\UsageBilling\Metrics {
    use WHMCS\UsageBilling\Contracts\Metrics\MetricInterface;

    class Usage
    {
        public function __construct(public $value) {}
    }

    class Metric implements MetricInterface
    {
        public ?Usage $usage = null;

        public function __construct(public string $systemName, public string $displayName, public string $type, public Units\Accounts $units) {}

        public function withUsage(Usage $usage): self
        {
            $new = clone $this;
            $new->usage = $usage;
            return $new;
        }
    }
}

namespace WHMCS\UsageBilling\Metrics\Units {
    class Accounts
    {
        public function __construct(public string $label) {}
    }
}
