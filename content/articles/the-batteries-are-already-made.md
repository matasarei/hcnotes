---
title: The Batteries Are Already Made
date: 2026-09-07
description: The other objection to Tabby is that building it with AI is not ethical. What the courts and the code say, and what you give up by saying no.
tags: [ai, ethics, open-source, haiku, copyright]
---

> **TL;DR** - The harder objection to Tabby isn't "slop", it's that building
> it with AI is not ethical. On copyright: nobody can certify where generated
> code came from, but nobody certifies a human's patch either, and no court
> has found training to be theft. Training is a sunk cost. The fork
> kept out of Haiku's way and was still called disrespectful, which says the
> objection is to AI itself. Meanwhile the code fixed six bugs in Haiku's own
> tree. Use it or don't, but know what you give up.

[Last week](/article/articles-the-alternative-is-nothing) I wrote about Tabby,
the fork that got Haiku booting on PowerPC Macs after twenty years. That dealt
with "slop". The harder objection is a different one: fine, it boots, but it's
not ethical to build it this way.

When that argument
[got its own thread](https://discuss.haiku-os.org/t/what-are-the-ai-usage-guidelines-for-core-os-contributions/19606)
on the Haiku forum, a core developer gave four reasons: copyright, the
climate cost of the models, the badly paid people who label their training
data, and lock-in to closed tools. It's a consistent position from someone
who doesn't fly or drive for the same reasons, and who doesn't forbid
anyone else.

Copyright comes first, because it's the one that sounds like theft. Nobody
can certify where generated code came from, the argument goes. Fair. But
who certifies where a human's code came from? I couldn't find a
contributor agreement or a sign-off rule at Haiku. You put your name and
the MIT notice at the top of the file, as the
[coding guidelines](https://www.haiku-os.org/development/coding-guidelines)
say, and a reviewer reads the code. Nobody asks whether you typed it,
pasted it from Stack Overflow or brought it from an old job. The project
trusts the person, and the person answers for it. A model can repeat a
licensed snippet [verbatim](https://arxiv.org/html/2408.02487v1) too: same
risk, same review, same person answering for it.

And training isn't theft either, so far. In
[Bartz v. Anthropic](https://natlawreview.com/article/ai-vs-authors-update-court-approves-historic-anthropic-settlement-while-meta)
the court ruled that training on lawfully bought books is fair use. What got
punished, with a $1.5 billion settlement, was downloading them from pirate
libraries: a wrong by the model maker that I can neither commit nor undo
from my desk.

## The batteries are already made

That leaves climate and labour. Someone mined the lithium, someone built the
factory, someone stood at the line. The batteries exist, and whether I buy
one changes nothing about that. A model is the same object. Training is a
sunk cost: Claude exists whether I subscribe or not, and my not subscribing
un-trains nothing. What I pay for is running it, and for a hobby operating
system that's the small part.

And everyone in this argument types on the same batteries. Can anyone in
that forum thread guarantee their laptop was made the "ethical" way?
Software has grey areas too. Haiku itself recreates BeOS, a commercial
system, down to its API. Nobody calls that theft: they studied someone
else's work and wrote their own, which is not far from what a model does.
[My launcher](/article/articles-my-own-private-azeroth) runs a 2010 game its
publisher no longer sells. Each of these is a line somebody drew.

The Haiku developer's line was cultural: show that software can still be
built without LLMs. That's a fair choice for their project, not a duty for
mine, and Sean Malseed, who built Tabby, honoured it. He didn't submit the
code. He forked, named it, and said so on the first screen.

I thought that settled it. Then I opened a
[pull request](https://github.com/ActionRetro/Tabby-PPC/pull/1) on the fork
to replace the AGENTS.md it inherited from Haiku, which still says "No
AI-generated code" in a tree built almost entirely with it. The first reply
called iterating on Haiku's work with LLMs at all disrespectful. Not
illegal, the commenter agreed, just "spitting in the face" of the
developers' wishes. Another Haiku user pointed out that the upstream policy
is about licence uncertainty, and the thread ended with "Enjoy your orphan
grinding machine".

That isn't one of the four reasons. Some people don't want AI anywhere near
this code, in anyone's project. They're allowed to feel that, but nothing
will answer it, because it isn't asking a question.

## Where the AI actually wins

"There is no chance that LLM generated code would meet Haiku's high
standards" is a claim about code, and code can be read. So I diffed
[Tabby](https://github.com/ActionRetro/Tabby-PPC) against the upstream
commit it forked from. The authored work is about 18,000 lines across 265
files, the missing organs of a twenty-year-old skeleton: PCI, interrupts,
ATA, sound, USB, AltiVec. Haiku's own checkstyle tool puts it in the same
band as upstream's drivers. There are three TODOs in the whole thing, every
commit explains the symptom, the cause and what was checked, and 163 of the
174 commits name the model that helped. Nothing is hidden.

While bringing up PowerPC, it also found and fixed six bugs in *shared*
Haiku code, the code every architecture runs, that x86 never triggered:

- dangling pointers left by a job destructor crashed the launch daemon;
- the package daemon freed a package twice when a commit failed;
- the launch daemon's restart throttle was still a TODO;
- a half-initialised ICU object crashed two locale formatters;
- the boot scan gave up before a slow USB disk appeared;
- an atomic test-and-set in a public header used a weak compare-exchange,
  which x86 hides.

They were real. A month later Haiku
[fixed the ICU crash on its own](https://github.com/haiku/haiku/commit/dfaff659fa944da59db4014f50cde2daea9415bd),
but worse: one check in one formatter, with the broken object kept around.
Tabby's patch throws it away where it's created and covers both. The other
formatter still has the bug in master, and the weak compare-exchange is
still there too, as I write this.

Under Haiku's policy none of these patches can be submitted, and nobody is
trying: in that pull request I offered a rule that nothing from the fork
ever goes upstream. That's the cost of the standard: a rule that forbids the
tool which found these bugs keeps them, until a human trips over the same
one months later. You don't have to let it write your kernel. But not
letting it *review* your kernel is, on this evidence, worse.

## If you still disagree

Then you have an honest option: models trained only on data their makers can
account for. [Comma](https://arxiv.org/abs/2506.05209) uses only openly
licensed text.
[Apertus](https://www.cscs.ch/science/computer-science-hpc/2026/apertus-15-building-the-next-generation-of-open-ai-infrastructure),
whose 1.5 release came out in July, respects website opt-outs, even
retroactively. [Olmo 3](https://arxiv.org/abs/2512.13961) publishes every
token it was trained on. All three publish their weights, which answers
lock-in too: they run on your hardware, and nobody can cancel them from
under you.

Here's the price. They are still a generation or two behind, and none of
them would have produced Tabby. They are weaker precisely *because* they are
careful: less data, chosen more strictly. And they still run on the same
batteries. You pick where you stop, and that's fine, but your stop is not a
rule for me, any more than mine is for Haiku. They chose. I respect it. If I
ever want their kernel to do something it doesn't, I'll do what Sean did
and fork it.

Others already have. [RenkuOS](https://renkuos.org/) forked Haiku in
September for exactly this reason, so that AI-assisted code is allowed, and
it still pulls in Haiku's changes every week. Since November it has merged
more changes than Haiku itself, from about as many people. The people who
wanted the tools didn't argue in the forum. They left and kept building.

## The score

Use it or don't. That's your call, and nobody should make it for you. But
know what you give up: things built in weeks by people who had the idea and
the judgement but not the years to type it out, and bugs found in code that
humans had read for decades. What you avoid in exchange is a theft no court
has found, a training cost sunk before you showed up, and a supply chain
every tool on your desk already shares. If a court ever rules that learning
itself is infringement, I'll write the follow-up. Until then, the
alternative is still nothing, and nothing has never fixed a bug.

> **Update, 2026-12-07.** Re-reading this, it took too long to get to the
> point, so it's shorter now. The argument has since moved to
> [a pull request](https://github.com/ActionRetro/Tabby-PPC/pull/1) I opened
> on the fork, and it showed me the objection is to AI itself, so I wrote
> about that too. Checking the six bugs again, I found Haiku had fixed one
> on its own, which I missed the first time. The open models are newer,
> there's a note on RenkuOS, an AI-friendly fork that started the same week
> this was published, and the section about my own projects is gone; it
> wandered off topic.
