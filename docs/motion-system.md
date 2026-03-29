# FlowOS Motion System

This project uses a shared motion layer to keep animations predictable and scalable.

## Structure

```text
resources/css/motion/
  tokens.css
  transitions.css
  utilities.css

resources/js/motion/
  utilities.js
  observers.js
  orchestrator.js
```

## Tokens

Use token variables instead of hardcoded timings:

- `--motion-duration-micro` for tiny UI feedback
- `--motion-duration-fast` for hover + button transitions
- `--motion-duration-medium` for reveal/route transitions
- `--motion-duration-slow` for larger narrative transitions

Easing tokens:

- `--motion-ease-standard` default UI transitions
- `--motion-ease-out` exit emphasis
- `--motion-ease-spring` playful/elastic micro interactions

## State Convention

Prefer explicit state hooks:

- `.is-idle` / `data-state="idle"`
- `.is-entering` / `data-state="entering"`
- `.is-visible` / `data-state="visible"`
- `.is-leaving` / `data-state="leaving"`

Use `data-motion="managed"` for elements controlled by JS reveal utilities.

## Reduced Motion

Global reduced-motion safety is enforced in `motion/utilities.css`.
Always ensure critical interactions are understandable with animation disabled.

## Debug Mode

Enable runtime debug logging in browser console:

```js
window.__FLOWOS_DEBUG_ANIMATIONS__ = true;
```

This logs listener setup/teardown and reveal transitions from motion utilities.

## Orchestrator API

Use the central motion orchestrator for coordinated flows:

```js
import { motion } from '@/motion/orchestrator';

motion.enter(el);
motion.leave(el);
motion.sequence([
  { el: cardA, type: 'enter', options: { preset: 'fade-in', duration: 180 } },
  { el: cardB, type: 'enter', options: { preset: 'slide-up', delay: 60 } },
]);
```

Preset shortcuts:

- `motion.fadeIn(el, options)`
- `motion.slideUp(el, options)`
- `motion.scaleIn(el, options)`

State guards are enforced internally to avoid duplicate transitions (`entering -> entering`, `leaving -> leaving`).
