// Local pre-commit aid: report paths only, never the matched content.
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const paths = execFileSync('git', ['ls-files', '--others', '--exclude-standard', '-z']).toString().split('\0').filter(Boolean);
const checks = [
    ['private key material', /-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/],
    ['GitHub token pattern', /\b(?:ghp_|github_pat_|gho_)[A-Za-z0-9_]{20,}\b/],
    ['application key pattern', /(?:^|\n)\s*APP_KEY\s*=\s*base64:[A-Za-z0-9+/=]{30,}/],
    ['personal email address', /[A-Z0-9._%+-]+@(?:gmail|yahoo|outlook|hotmail)\.[A-Z]{2,}/i],
];
const flagged = [];
for (const path of paths) {
    const data = readFileSync(path);
    if (data.includes(0)) continue;
    const text = data.toString('utf8');
    const reasons = checks.filter(([, pattern]) => pattern.test(text)).map(([label]) => label);
    if (reasons.length) flagged.push(`${path}: ${reasons.join(', ')}`);
}
console.log(`Candidate files: ${paths.length}; files requiring manual review: ${flagged.length}`);
for (const line of flagged) console.log(line);
console.log('This limited scan does not prove files or images are safe. Review all candidates, assets, and history before staging or sharing.');
