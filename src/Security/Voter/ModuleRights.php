<?php

declare(strict_types=1);

namespace S2low\Security\Voter;

use S2low\Enum\Module;

final readonly class ModuleRights
{
    private const string NO_PERMISSION = 'NONE';
    private const string MODIFICATION = 'RW';
    private const string VISUALISATION = 'RO';
    private const string CREATION = 'CS';
    private const string TRANSMISSION = 'TT';

    public function __construct(
        public Module $module,
        public bool $isModuleActive,
        public bool $isAccountActive,
        public bool $isGrantedToAuthority,
        public ?string $permission,
    ) {
    }

    public function grantsEntry(): bool
    {
        $enteringPermissions = $this->module === Module::ACTES
            ? [self::VISUALISATION, self::MODIFICATION, self::CREATION, self::TRANSMISSION]
            : [self::VISUALISATION, self::MODIFICATION];

        return $this->isGrantedToAuthority && in_array($this->permission, $enteringPermissions, true);
    }

    public function grantsAccess(): bool
    {
        return $this->isGrantedToAuthority && $this->permission !== null && $this->permission !== self::NO_PERMISSION;
    }

    public function grantsEdition(): bool
    {
        return $this->grants(self::MODIFICATION);
    }

    public function grantsCreation(): bool
    {
        return $this->grants(self::CREATION);
    }

    public function grantsTransmission(): bool
    {
        return $this->grants(self::TRANSMISSION);
    }

    private function grants(string $specificPermission): bool
    {
        return $this->isGrantedToAuthority
            && in_array($this->permission, [self::MODIFICATION, $specificPermission], true);
    }
}
