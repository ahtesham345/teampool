# AI-LOG

## Setup
- Plan: scaffolded with Breeze (Vue/Inertia) + Pest, wrote CLAUDE.md before any feature code.
## Part 1: Allocation
- Plan: tests first, then service. Largest remainder method with integer-only math.
- Checked: PHP silently turns int overflow into float, so I added an overflow guard.
- Checked: duplicate ids would silently drop a member, so I throw on them.
