# FreeDSx LDAP CLI

CLI admin tools for a [FreeDSx LDAP](https://github.com/FreeDSx/LDAP) server.

**Note**: This is under development and has no release yet.

# Requirements

PHP 8.3+ is required.

# Installation

```bash
git clone https://github.com/FreeDSx/LDAP-CLI.git
cd LDAP-CLI
composer install --no-dev
bin/freedsx-ldap list
```

# Connecting

Every command that talks to a server takes these options:

| Option | Environment variable | Description |
|---|---|---|
| `--uri` | `FREEDSX_LDAP_URI` | `ldap://host`, `ldaps://host` or `ldapi://%2Fpath%2Fto%2Fsocket` |
| `--profile` | `FREEDSX_LDAP_PROFILE` | A [saved profile](#profileset-profilelist-and-profileremove) to use instead of `--uri`. |
| `--bind-dn` | `FREEDSX_LDAP_BIND_DN` | The DN to bind as. The bind is anonymous without one. |
| `--password-file` | `FREEDSX_LDAP_PASSWORD` | A file holding the password. The variable holds the password itself. |
| `--starttls` | | Encrypt an `ldap://` connection. |
| `--ca-file` | | The CA certificate to verify the server with. |
| `--allow-cleartext` | | Allow passwords over an unencrypted `ldap://` connection. |

On a terminal, you are asked for the password if it is not given.

Give a server or a profile, not both. The profile named `default` is used when neither is given. Add `-v` to see which
server is used.

An option wins over the profile, and the profile wins over the environment. The bind DN and password in the environment
are only used with the server in `FREEDSX_LDAP_URI` or the profile in `FREEDSX_LDAP_PROFILE`, if one is set. The password
is only used with the DN in `FREEDSX_LDAP_BIND_DN`, if it is set. A saved password file is only used with the saved DN.

# Commands

## entry:create

Create an entry from its DN and attributes. Repeat an attribute to give it more values:

```bash
bin/freedsx-ldap entry:create --uri ldaps://ldap.example.com --bind-dn cn=manager,cn=config \
    ou=people,dc=example,dc=com objectClass=organizationalUnit description=People
```

Create entries from LDIF, by file or from standard input:

```bash
export FREEDSX_LDAP_URI=ldaps://ldap.example.com
export FREEDSX_LDAP_BIND_DN=cn=manager,cn=config

bin/freedsx-ldap entry:create --ldif people.ldif
cat people.ldif | bin/freedsx-ldap entry:create --ldif=- --password-file password.txt
```

Give `userPassword` without a value to be asked for the password of the new entry:

```bash
bin/freedsx-ldap entry:create cn=amy,ou=people,dc=example,dc=com objectClass=person sn=Lee userPassword
```

Without a terminal, a password can only be given in LDIF.

Entries are created one at a time. The command stops at the first one that fails, and entries already created are kept.

## user:create

Create a user by username and name. You are asked for the password twice:

```bash
bin/freedsx-ldap user:create amy --first-name Amy --last-name Lee --mail amy@example.com \
    --base-dn dc=example,dc=com --users-path ou=staff
```

This creates `uid=amy,ou=staff,dc=example,dc=com` as an `inetOrgPerson`. Give more attributes as `name=value`. The full
name (`cn`) is built from the names unless you give one.

Save `--base-dn` and `--users-path` in a [profile](#profileset-profilelist-and-profileremove) to leave them out. The users
path is relative to the base DN, and has to exist.

Use `--new-password-file` to read the password from a file, or `--no-password` to create the user without one. One of
them is needed when there is no terminal.

A username that is already used below the base DN is refused, as the server cannot tell two users apart by it when they
log in. Only entries you can read are checked.

## user:password

Set the password of a user. You are asked for it twice, with the DN of the user shown:

```bash
bin/freedsx-ldap user:password amy
```

Give the user as a username, as an attribute and value, or as a full DN:

```bash
bin/freedsx-ldap user:password mail=amy@example.com
bin/freedsx-ldap user:password uid=amy,ou=staff,dc=example,dc=com
```

A username or an attribute is searched for below `--base-dn`, or the base DN in a profile. If more than one entry has it,
the first few are listed and nothing is changed. Only entries you can read are found. A full DN is used as it is, without
a search.

Use `--generate` to have the server choose the password. It is printed once, even with `-q`. Use `--new-password-file` to
read the password from a file.

You are told if the user has to change the password at the next login, or cannot log in because the account is disabled.

## user:unlock, user:disable and user:enable

Change whether a user can log in. Give the user in the same ways as for [user:password](#userpassword):

```bash
bin/freedsx-ldap user:unlock amy
bin/freedsx-ldap user:disable amy
bin/freedsx-ldap user:enable amy
```

* `user:unlock` is for a user who was locked out by too many failed logins. The password stays the same.
* `user:disable` keeps a user from logging in until `user:enable` is used. A connection the user already has can be used
  for a few more seconds at most, and is then closed at the next request.

`user:unlock` never enables a user who was disabled. You are told which of the two commands to use.

Only an administrator can use these commands by default. The server can allow others to, such as a help desk, with
`RulePresets::accountUnlock()`.

A user can also be refused because of the start and end time of the account, or because it was not used for too long.
These commands do not change that. You cannot disable the account you are logged in as.

## group:create

Create a group by name:

```bash
bin/freedsx-ldap group:create developers --description "Development team" \
    --base-dn dc=example,dc=com --groups-path ou=groups
```

This creates `cn=developers,ou=groups,dc=example,dc=com` as a `groupOfNames` without members. Give more attributes as
`name=value`.

Use `--member` for each member to start with, or `--members-file` for a file with one on each line:

```bash
bin/freedsx-ldap group:create developers --member amy --member mail=bob@example.com
bin/freedsx-ldap group:create developers --members-file members.txt
```

Members are given and looked up in the same way as for
[group:members:add](#groupmembersadd-and-groupmembersremove). The group is not created if any of them is not found. If
the file is too long for one request, split it and add the rest with `group:members:add`.

Save `--base-dn` and `--groups-path` in a [profile](#profileset-profilelist-and-profileremove) to leave them out. The
groups path is relative to the base DN, and has to exist.

## group:members:add and group:members:remove

Change who is a member of a group. Give the group first, and then the members:

```bash
bin/freedsx-ldap group:members:add developers amy bob
bin/freedsx-ldap group:members:remove developers bob
```

Give the group by name, as an attribute and value, or as a full DN. It has to be a `groupOfNames`. Give members in the
same ways as for [user:password](#userpassword). A group can be a member of another group:

```bash
bin/freedsx-ldap group:members:add developers mail=amy@example.com cn=contractors
```

Use `--members-file` for many members at once, with one on each line, by file or from standard input:

```bash
bin/freedsx-ldap group:members:add developers --members-file members.txt
cat members.txt | bin/freedsx-ldap group:members:add developers --members-file=-
```

All of the members are looked up first. If any of them does not exist, or more than one entry matches, you are told which
and nothing is changed. You are also told who was already a member, or was not one.

The members are sent to the server as one change, which has to fit in the largest request it accepts. By default that is
enough for tens of thousands of members. Split a longer file into several.

## password-policy:create, password-policy:list and password-policy:show

Create a password policy that every node of the server shares:

```bash
bin/freedsx-ldap password-policy:create staff --min-length 14 --max-failures 5 --lockout-duration 15m
bin/freedsx-ldap password-policy:list
bin/freedsx-ldap password-policy:show staff
```

The settings are listed first, and nothing is created until you confirm them. Use `--yes` to skip the question, which is
needed when there is no terminal.

Settings you leave out get the defaults of a new server, and not the values of the current default policy. The list shows
which ones those are. Use `none` to go without a setting, such as `--min-length none`.

| Option | Description |
|---|---|
| `--min-length`, `--max-length` | How many characters a password has. |
| `--history` | How many old passwords cannot be used again. |
| `--min-age` | How long a user has to wait before changing the password again. |
| `--max-age` | How long until a password expires. |
| `--expire-warning` | How long before that the user is warned. |
| `--grace-logins` | How many times a user can still log in with an expired password. |
| `--max-idle` | How long an account can go unused before it is locked. |
| `--must-change` | The user has to change a password that someone else set. |
| `--safe-modify` | The user has to give the old password to change it. |
| `--max-failures` | How many wrong passwords in a row lock the account. |
| `--lockout-duration` | How long it stays locked. Without it, until [user:unlock](#userunlock-userdisable-and-userenable) is used. |
| `--failure-interval` | How long until a wrong password no longer counts. |
| `--min-delay`, `--max-delay` | How long the answer to a wrong password is delayed. The delay doubles each time, up to the longest. |
| `--storage-scheme` | How new passwords are stored, such as `argon2id`. |

A time is a number of seconds, or has a unit: `90d`, `12h`, `15m` or `30s`.

Give the other settings by the name of their attribute, such as `pwdCheckQuality=strict`. These are `pwdCheckQuality`,
`pwdGraceExpiry`, `pwdAllowUserChange`, `pwdLockout` and `pwdMaxRecordedFailure`.

Common mistakes are refused, such as settings that contradict each other or need another one to work. For a policy that
already exists, `password-policy:show` points them out.

Only the manager of the server can use these commands for shared policies. Give `password-policy:show` a full DN for a
policy that is kept somewhere else.

Use `--branch` for a policy that applies to all of the users under a branch, without assigning it to each of them:

```bash
bin/freedsx-ldap password-policy:create staff --branch ou=staff,dc=example,dc=com --min-length 14
bin/freedsx-ldap password-policy:show cn=staff,ou=staff,dc=example,dc=com
```

It applies at once, and to users that are added later. A policy that was assigned to a user comes first, and so does the
one of a branch below it that the user is in. The policy is kept directly under the branch, and the entry of the branch
is given an `administrativeRole` if it has none.

A branch can have one policy. An administrator can create one, and is shown the policies of branches by
`password-policy:list`.

## password-policy:edit

Change some settings of a password policy. They are given in the same way as for
[password-policy:create](#password-policycreate-password-policylist-and-password-policyshow):

```bash
bin/freedsx-ldap password-policy:edit staff --max-age 90d --expire-warning 7d
bin/freedsx-ldap password-policy:edit staff --max-age none --expire-warning none
```

You are not asked first. The change applies at once to everyone who has the policy. The default policy is the one of
every user who was not given another.

Settings you leave out stay as they are, except for a few that have to follow. Lockout is turned on or off with
`--max-failures`, and `--min-delay` can also change the longest delay. The old and new values of everything that changed
are shown.

A change is refused if it does not work together with the settings the policy already has.

Only the manager of the server can change shared policies. Give a full DN for a policy that is kept somewhere else.

## password-policy:assign, password-policy:unassign and password-policy:default

Choose which users a password policy is for:

```bash
bin/freedsx-ldap password-policy:assign staff amy bob
bin/freedsx-ldap password-policy:unassign amy
bin/freedsx-ldap password-policy:default staff
```

You are shown which users are changed, or which default is replaced, and have to confirm it. Use `--yes` to skip the
question, which is needed when there is no terminal.

A policy that was assigned to a user takes the place of any other. After `password-policy:unassign`, the user gets the
policy that applies without one, which is usually the default.

Users are given in the same way as for [user:password](#userpassword). All of them are looked up first, and nothing is
changed if any of them is not found. After that they are changed one at a time. If one fails, the command stops, and you
have been told which users were changed.

A policy cannot be assigned to a group or a branch such as `ou=staff`, as the users in it would not get it. For a
branch, create one with [--branch](#password-policycreate-password-policylist-and-password-policyshow).

An administrator can assign shared policies. Only the manager of the server can choose the default, which has to be a
shared policy.

## profile:set, profile:list and profile:remove

Save the connection settings for a server under a name:

```bash
bin/freedsx-ldap profile:set default --uri ldaps://ldap.example.com --ca-file ca.pem \
    --bind-dn cn=manager,cn=config --base-dn dc=example,dc=com --users-path ou=staff --groups-path ou=groups
bin/freedsx-ldap profile:list
bin/freedsx-ldap profile:remove default
```

A profile is saved as a whole, from the options alone. Use `--force` to replace one. A password is never saved, only the
path given with `--password-file`.

Profiles are kept in `~/.config/freedsx-ldap/config.json`, under `XDG_CONFIG_HOME` if it is set, or in
`%APPDATA%\freedsx-ldap\config.json` on Windows. Except on Windows, the file is refused if it belongs to another user or
other users can change it. A file that belongs to root is accepted.

# Exit Codes

| Code | Meaning |
|---|---|
| 0 | Success. |
| 1 | The command failed and nothing was changed. |
| 2 | The input is not valid and nothing was sent. |
| 3 | The command failed after making a change, or it is unknown whether a change was made. |
