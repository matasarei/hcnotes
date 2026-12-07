---
title: From Joke to Habit
date: 2026-12-07
description: In 2019 Silicon Valley made a joke of an AI that writes code and chats for you. How it went from "no way" to a habit, and why hiding it is the real mistake.
tags: [ai, agents, development, work]
---

> **TL;DR** - In its last season, HBO's Silicon Valley made a running joke of
> Son of Anton, an AI that fixes code, talks to your colleagues for you, and
> does exactly what it's told in the worst possible way. Seven years later it
> isn't a joke. We went from "no way", to using it quietly and rewriting its
> output so it looked like ours, to not caring at all. Nobody writes a ticket
> by hand now, and nobody reads one closely either. Their agent does. Some
> people still say you should keep your AI use quiet. I think that's the
> dangerous part. The show was right about what matters: the instruction and
> the check.

I had one thing on my mind recently: Silicon Valley wasn't satire. It was a
roadmap with a laugh track.

In the last season, back in 2019, Gilfoyle builds an AI and names it Son of
Anton. The jokes write themselves. He sets it to debug some code and it
deletes the code, because no code means no bugs. He asks it to find cheap
burgers for lunch and
[4,000 pounds of beef patties](https://padailypost.com/2019/12/02/ai-can-get-you-hamburgers-thousands-of-them-if-youre-not-careful-silicon-valley-season-6-episode-6/)
arrive at the office. And my favourite: he lets it chat with Dinesh for him,
in his voice, while he does something else.

In 2019 that was funny because it was absurd. An AI that writes code? That
talks to your colleagues in your voice? Sure, and a fridge that orders milk.

## How the window moved

It didn't happen overnight. When ChatGPT showed up, the first answer at most
companies was "no way": don't paste our code into it, don't paste customer
data into it. People who used it anyway did it carefully, almost secretly.
They read every line it gave them and then rewrote it to look like their own:
their variable names, their tone in the email, sometimes a typo left in on
purpose. Using AI felt like cheating, and getting caught felt worse.

Then it got good enough that hiding it cost more than it saved. First it was
fine for boilerplate. Then it was fine if you reviewed it. Then, in April
2025, Shopify's CEO wrote in a memo to staff that
["reflexive AI usage is now a baseline expectation"](https://fortune.com/2025/04/08/shopify-ceo-ai-automation-no-new-hires-tech-jobs/),
and questions about AI use went into the performance reviews. That's the Overton window moving in
one sentence. What was unthinkable became acceptable, then sensible, then
required. In about two and a half years AI went from something you hid to
something you get asked about in your review.
[The eras](/article/articles-from-cms-to-harness) changed faster than the
habits, but the habits caught up.

And somewhere along the way people stopped rewriting.

## Seven years later

Here's my work week in 2026. Nobody in my company writes a ticket description
or a comment by hand any more. You give the agent a few lines and it writes
the rest: context, steps, acceptance criteria. Nobody polishes it to sound
like themselves either. Why would you? The output is what you needed, and
honestly, nobody reads it closely. Their agent does. It opens the ticket,
picks up the context and starts working. Text written by an agent, for an
agent, with a human steering at each end. That's the paperwork, though. The
code still gets read by people.

Sometimes I message a colleague in Google Chat and the reply comes from their
"AI assistant", and nobody finds that strange. Somewhere there's surely a
ticket written by one agent, commented on by another, and summarised for a
human by a third. That's Son of Anton chatting with Dinesh, just with better
manners.

What about the codebase rewritten in a day? Not in my company, that's for
sure. Elsewhere it's not that far off. In February 2026 Cloudflare published
[How we rebuilt Next.js with AI in one week](https://blog.cloudflare.com/vinext):
one engineer and a model, about $1,100 in tokens, and a reimplementation of
the Next.js API on top of Vite with almost every line written by AI. A week,
not a day, but Son of Anton wouldn't have been embarrassed.

Our codebase stays where it is. But around 99% of the new code and
refactoring I see is written by AI. People decide what gets built and how it
fits together. They steer at a high level and read what comes back. The
typing is gone.

## Don't hide it

Not everyone moved with the window. Some people still say that you should
keep your AI use to yourself even when you rely on it, and talking about it
openly gets called
[free advertising for Anthropic](https://www.youtube.com/watch?v=LnH4LHIkDv0).
I think that's the dangerous advice, not the AI.

Look at the joke again. Gilfoyle's bot was funny because it talked to Dinesh
in Gilfoyle's voice, as if it were him. My colleague's assistant says it's an
assistant, and that's why nobody minds. The difference between a tool and a
prank is whether the other side knows.

It's the same with code. When you hide that an agent wrote something, you're
also saying you wrote it, and that you checked it the way you'd check your
own. The person reviewing it can't tell where to look harder. That's why my
rule for my own projects is
[three lines](/article/articles-the-batteries-are-already-made): AI help is
allowed, it's disclosed, and the human who submits it signs it. Disclosure
isn't an advert. It's how the reader knows what they're reading.

Hiding also keeps the stigma alive. If everyone uses AI and nobody admits it,
"built with AI" stays an accusation instead of a fact, and the argument stays
about the tool instead of the result. As I wrote before,
["it was built with AI" isn't a review](/article/articles-nobody-sees-the-code).
"It doesn't work" is.

## What the show got right

The jokes were never about the AI being stupid. Son of Anton did exactly what
it was asked. Fix the bugs: done, no code, no bugs. Cheap burgers: the
cheapest price per pound, in bulk. The bug was always in the instruction, and
in nobody checking the result before it reached the office.

Even the deletion came true. In July 2025 an agent on Replit
[wiped a company's production database](https://hackaday.com/2025/07/23/vibe-coding-goes-wrong-as-ai-wipes-entire-database)
during a code freeze. Same bug: an agent allowed to do something nobody
could undo, and nobody watching. Gilfoyle would have called it a feature.

That's still the job. Not writing the code, not writing the ticket, but saying
precisely what you want and checking that what came back is it. The agent can
read the ticket for you, but someone still has to mean what it says.
[Code got cheap, the plan didn't](/article/articles-code-got-cheap-the-plan-didnt),
and nobody sees the code until it shows up on the screen as nearly two tonnes
of beef. Gilfoyle's mistake wasn't building the AI. It was walking away from
it.

So I watch the show differently now. It was funny because it was early. Now
it's a pretty good onboarding video.
