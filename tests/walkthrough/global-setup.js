import { execFileSync } from 'node:child_process';
import e2eSetup from '../e2e/global-setup.js';
import { E2E_ENV } from '../e2e/env.js';

// The browser tests' fresh seeded database, plus the leader the walkthrough is filmed as (WalkthroughLeaderSeeder).
export default function globalSetup() {
    e2eSetup();
    execFileSync('php', ['artisan', 'db:seed', '--force', '--class=Database\\Seeders\\WalkthroughLeaderSeeder'], { env: { ...process.env, ...E2E_ENV }, stdio: 'inherit' });
}
