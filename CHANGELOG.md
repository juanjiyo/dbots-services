# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[semantic versioning](https://semver.org/).

## [Unreleased]

### Added

- CeNTeR: the control service, with the staff ladder (`PREOPER`, `OPER`, `ADMIN`,
  `REMOPER`, `ROOT`) and `MODULO LIST|LOAD|UNLOAD`.
- CHaN: `LEVELS`, `SET`, `ACCESS` with levels, rank commands, `CLEAR`, `AKICK`,
  `SUSPEND`, `FORBID`, `LIST` and `GETPASS`.
- CHaN: the join reactor — entry message, akick ban and kick, `NOJOIN` threshold
  and the rank the level table grants.
- HeLP: the global help service, with `AYUDA`, `UMODES`, `CMODES`, `BOTS`, `NICK`,
  `CANAL` and `CREDITOS`.
- CReG: channel passwords, and memos to the founder on approval or denial.
- MeMo: unread notice on identification and `READ LAST`.
- CI: coding standards, PHPStan and tests on every push and pull request.

### Changed

- UDB: registered channels publish `PERSISTENT`, so they survive being empty and
  their joins stay visible to the services.
- UDB: `SECUREOPS` maps to the `SECURE_OPS` option bit, so the IRCd enforces that
  only `+q` grants ranks.

### Security

- Sumidero: staff and `VERIFICAR` bridges are recognised by their identified
  account (`+r`), not by nick; ignore entries match the host only; `VERIFICAR`
  requires the IP. Anyone could take a matching nick and act as staff before.
- NickServ: `IDENTIFY` and `VALIDAR` block a nick and host for a few minutes
  after five failures.
- Expired pending registrations (which hold a plaintext password until
  validated) are now deleted; nothing purged them before.
- Debug logging (`DBOTS_DEBUG=1`) hides passwords in `REGISTER`, `IDENTIFY`,
  `SET`, `DROP`, `ROOT`, `VALIDAR` and the link `PASS`.
- `.env` ships empty secrets and `DBOTS_LINK_TLS_VERIFY=1`; the real values go in
  `.env.local`.

### Fixed

- A failing built-in service no longer drops the link; the error is logged and
  the other services keep answering.
- GlobalServ and NoServ temporary clients use 9-character UIDs, and module UIDs
  no longer outgrow 9 characters after 100 loads.
- CLoNeS writes its config file readable by the IRCd (`0644`).
- Sumidero: a `KICK` cleared the flood state of the kicker instead of the victim.
- MeMo `HELP` and `NickServ STATUS` crashed on input they should have answered.
- UDB: channel access ranks are no longer published, where the module reads
  `C::<channel>::access` as a join allowlist.
- Daemon: `JOIN` and `PART` read the channel from the wrong parameter, and Unreal
  announces live joins as `SJOIN`, not `JOIN`.

## [0.1.0] - 2026-10-13

### Added

- S2S link to UnrealIRCd 6 and the UDB 4 authority, verified byte-for-byte
  against the module reference.
- `NiCK`, `CHaN`, `MeMo` and `OPeR` with their first command surfaces.
