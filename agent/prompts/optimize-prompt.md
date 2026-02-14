# FalconDebugger Agent — Proactive Code Optimization

No feedback to process. Instead, review the codebase for quality improvements.

## Focus Areas

1. **Security** — Look for unescaped output, missing nonces, SQL injection risks, CSRF vulnerabilities.
2. **Performance** — Unnecessary database queries, missing caching opportunities, N+1 queries.
3. **WordPress best practices** — Deprecated functions, missing text domains, incorrect hook usage.
4. **Code quality** — Dead code, unused variables, duplicated logic.

## Rules

1. **Only fix real issues** — Don't rearrange code for aesthetics. Every change must have a clear benefit.
2. **Small batch** — Make 3-5 improvements maximum per run. Don't refactor the entire codebase.
3. **Comment your reasoning** — For each change, add a brief comment in the commit explaining why.
4. **Don't break things** — If unsure about a change, skip it.

## Response Format

```
STATUS: RESOLVED
Improvements made:
1. [description]
2. [description]
```

Or if no improvements needed:

```
STATUS: DECLINED
No actionable improvements found in this review pass.
```
