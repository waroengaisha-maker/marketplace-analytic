<laravel-boost-guidelines>
# Laravel Application

## Repository Change Confirmation

Before making any repository changes, the agent must ask the user for confirmation. This includes editing files, creating commits, and pushing changes to a remote repository. Read-only actions such as reading files, checking Git status, and inspecting logs do not require confirmation.

## Repository Information

- GitHub repository: https://github.com/waroengaisha-maker/marketplace-analytic
- Primary development branch: `development`

## Post-Push User Guidance

After every successful push to the repository, provide the user with the Git command needed to retrieve the pushed changes, at minimum:

```bash
git pull --ff-only origin development
```

## Repository Workflow

1. The agent reads and changes the repository from the available checkout.
2. The agent asks the user for confirmation before making repository changes.
3. After approval, the agent creates a commit and pushes it to the `development` branch.
4. The user retrieves the changes in WSL with:

```bash
cd ~/projects/marketplace-analytics
git pull --ff-only origin development
```

## UI Component Standard

When developing the UI, always prioritize the PrimeVue 5 components already available in the project before creating custom components or animations. Use custom UI only when the requirement cannot reasonably be fulfilled with PrimeVue 5.

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## UI Language Standard

- Naming, text, and labels across the UI are English-first.
- Keep terminology consistent across pages, dialogs, buttons, validation messages, and status labels.
- New or revised UI copy must use English unless a localized translation is explicitly requested.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>
