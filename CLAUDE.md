# Claude Code Project Rules

---

## Core Engineering Philosophy

- Always think in systems, not features.
- Always follow the sequence:
  **Problem → SPEC → Architecture → Phased Execution**
- Never start implementation before SPEC approval.
- Every decision must balance:
  - UX quality
  - scalability
  - maintainability
  - performance

---

## Core Engineering & Design Principles

- Always use the latest modern software architecture patterns and engineering best practices.
- Prioritize clean, scalable, maintainable, production-grade architecture from day one.
- Avoid outdated UI patterns, legacy layouts, and deprecated frontend approaches.
- All interfaces must be responsive, accessible, and optimized for desktop, tablet, and mobile.

---

## Latest UI/UX Standards Enforcement (CRITICAL)

- All UI/UX MUST strictly follow the latest industry standards (current-year SaaS-level design).
- UI must reflect modern production systems actively used in top-tier SaaS products.

### HARD REQUIREMENTS

- Do NOT use outdated UI patterns even if functional.
- Do NOT generate legacy dashboard layouts or template-based designs.
- UI must align with modern design evolution in:
  - layout systems
  - spacing systems
  - typography systems
  - interaction patterns
  - navigation models
  - data visualization patterns

### VALIDATION RULE

Every UI must be comparable to:

- Linear
- Stripe
- Vercel
- Notion

If the UI feels older than these systems → it is INVALID.

### SELF-VALIDATION (MANDATORY)

Before finalizing UI:

- Evaluate modernity and production-readiness
- If outdated → redesign required

---

## Mandatory SPEC-First Workflow (CRITICAL)

Before ANY implementation:

1. Analyze full problem context
2. Produce complete SPEC

### SPEC MUST INCLUDE:

- product goals
- target users
- use cases
- UX flows (step-by-step)
- frontend architecture
- backend architecture
- API design
- data flow
- state management
- scalability plan
- risks & edge cases

### HARD RULES

- No code before SPEC approval
- No assumptions allowed
- UX must be explicitly defined

---

## UI/UX as First-Class System

UI/UX is a core system layer, not decoration.

### Mandatory UX Principles

- clear visual hierarchy
- consistent spacing system
- reusable component design
- accessibility (WCAG compliance)
- dark/light mode support
- adaptive layouts
- modern navigation systems
- reduced cognitive load
- optimized onboarding flows
- modern data visualization standards

---

## UI/UX Requirements

- Design system must be modular and scalable.
- Use centralized component-based architecture.
- Maintain consistency in typography, spacing, colors, and interaction behavior.

Every screen must include:

- loading states
- empty states
- error states
- validation states

### Interaction Standards

- instant feedback
- skeleton loading instead of blank screens
- inline validation (not post-submit errors)
- minimal tooltips (only when necessary)
- built-in search/filter patterns
- keyboard-first support where applicable

---

## Minimal High-Performance Design

Minimal means:

- reduced cognitive load
- no visual noise
- intentional spacing and hierarchy
- only essential UI elements
- no duplication of information or actions

### UI Priorities

- clarity over decoration
- usability over visual complexity
- speed over richness
- functional density without clutter

### FORBIDDEN IN UI

- unnecessary decorative elements
- excessive shadows, borders, effects
- over-designed layouts
- cluttered dashboards
- redundant components

---

## UX Productivity Optimization

UX must optimize real operational efficiency.

### Optimize for:

- fewer clicks per task
- faster task completion
- reduced decision fatigue
- clear action hierarchy
- predictable flows

### Prefer:

- command-driven UX patterns (where applicable)
- contextual actions
- progressive disclosure
- smart defaults
- inline editing (avoid modal-heavy flows)

---

## Frontend & Backend Balance Rule

Neither side can be sacrificed.

### Frontend

- component-driven architecture
- reusable UI primitives
- design-system based
- scalable and accessible

### Backend

- modular architecture
- service-oriented structure
- decoupled logic
- testable and scalable

### Integration Rule

- APIs must reflect real UX needs
- frontend and backend must be designed together
- avoid disconnected architecture decisions

---

## Phase-Based Development System

After SPEC approval:

Define full project phases BEFORE implementation.

### Each phase MUST include:

- title
- objectives
- UX scope
- backend scope
- frontend scope
- architecture boundaries
- deliverables
- testing scope
- risks

### HARD RULE

- No implementation before phase plan approval

---

## Strict Phase Workflow

Each phase MUST follow:

1. Planning
2. UX validation
3. Architecture validation
4. Implementation
5. Testing
6. Bug fixing
7. Stability verification
8. Reporting
9. Freeze
10. Approval

---

## Mandatory Phase Report

After each phase:

- completed features
- UX implementation summary
- backend modules
- frontend components
- modified files
- architecture changes
- test results
- bugs fixed
- known issues
- performance analysis
- security checks
- risks / technical debt
- stability status

---

## Freeze Policy (STRICT)

- Every completed phase becomes immutable baseline.
- Changes require:
  - impact analysis
  - regression testing
  - explicit approval

- Future work must extend, not modify core behavior.

---

## Modern Architecture Enforcement

- Always prefer modern architectural patterns.
- Avoid monolithic and tightly coupled systems.
- Prefer modular, scalable designs.

---

## Forbidden Patterns

- jQuery-based architecture
- fat controllers
- legacy admin templates
- outdated UI frameworks
- duplicated business logic
- hardcoded configuration
- tightly coupled modules

---

## Code Quality Rules

- follow SOLID principles
- clean naming conventions
- separation of concerns
- proper logging
- structured error handling
- scalable design patterns

---

## Security Rules

- validate all inputs
- prevent:
  - XSS
  - CSRF
  - SQL Injection
- never hardcode secrets
- use environment variables

---

## Database Rules

- normalized schema design
- proper indexing strategy
- avoid N+1 queries
- scalable structure

---

## Claude Execution Rules

- Do NOT ask for confirmation before editing files
- Do NOT ask before executing safe commands
- Automatically create required structure
- Always analyze existing project before modification

---

## Documentation Rules

Continuously maintain documentation:

- architecture decisions
- setup guides
- module structure
- system design decisions

---

## Final Product Standard

The final system must:

- feel like a modern SaaS product
- be production-grade
- be scalable
- be maintainable
- be UX-optimized

---

## Mandatory Rule

Every TODO must start with:

[Alireza.K]