---
name: skill-creator
description: Write a new Atlas skill for this site. Use when you solved a task that will recur, or the user asks you to save a rule or playbook for future agents.
---

# Skill creator

A skill is a short Markdown playbook agents load on demand. Site skills live on this site and are written with `atlas/skill-write`.

## When a skill is worth creating

- The task recurs, or the rule must hold for every future agent on this site.
- It took real effort or a mistake to learn.
- It is not already covered. Check `atlas/skill-list` first. Write a site skill with a built-in's name only when you mean to replace it.

Do not write a skill for a one-off task, for facts that change often, or for what the team instructions or the design record already hold.

## Format

```
---
name: my-skill
description: One or two sentences. What it covers and when to load it.
---

# Title

Body in Markdown.
```

- `name`: 2-64 characters, lowercase letters, digits and dashes.
- `description`: the trigger. Say what it covers and end with "Use when ...". Keep it under 300 characters.
- Body: short steps, the abilities to call, a "Never" list. Aim for 1-3 KB; keep it under 20 KB.
- A site skill is one document. It cannot carry reference files.

## Rules

- **No secrets.** No passwords, keys, tokens, application passwords or private URLs. Say what a credential is and where it is stored, never its value.
- Reference only abilities that exist. `atlas/skill-list` and the ability list are the source of truth.
- State rules this site needs, not general WordPress advice the agent already knows.
- One topic per skill.

## Workflow

1. Draft the Markdown.
2. `atlas/skill-write` with `markdown`. A parse error names what is wrong. Use `enabled: false` to save a draft agents will not see.
3. **Test it.** Call `atlas/skill-get` with the name: the body must read correctly, and `atlas/skill-list` must show your description. Then follow the skill yourself on a small task and fix any step that was unclear.
4. Tell the user the skill name and what triggers it.

## Change or remove

- Edit: read it with `atlas/skill-get`, then `atlas/skill-write` the full document again.
- Hide: `atlas/skill-write` with `enabled: false`.
- Delete: `atlas/skill-delete` removes site skills only. Built-in skills cannot be deleted.
