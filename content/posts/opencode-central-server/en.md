For the last three weeks I've been working on a private fork of opencode. The first commit is dated 11 November. Today there are 182 commits of mine on top of the 22,000-odd that were already there. The fork adds one thing: a central server that every machine's opencode connects to, so my conversations show up in a web UI and a phone app instead of one terminal per machine.

## The relay

Central is a small server with a SQLite file. Each opencode instance opens one outbound WebSocket to it, so nothing on the machines has to be reachable from the internet. Setup is two commands:

```
opencode connect https://<central>
opencode rc
```

`connect` asks for a password and remembers the machine. `rc` runs as a daemon, keeps the link open, and prints a sign-in link with a QR code. The link works once and dies after 5 minutes. After that you get a 30-day cookie.

The first day was 18 commits: password login, machine tokens, pairing links, a container image and a k3s manifest. It runs on the same cluster as in [moving my server to k3s](/blog/moving-my-server-to-k3s), and a push to the dev branch deploys it by itself.

## Work and personal

A profile has its own password, machines, conversations and settings. A machine belongs to the profile whose password it connected with. Both profiles are reachable from the same UI, but nothing crosses over: memory, settings and search all stay inside one profile.

## The phone

The app is native (Expo), not a wrapped website. It came on 23 November, with notifications a day later. They skip a conversation the app already has open, "finished" only fires for runs over two minutes, and opening the conversation on the web clears the one on the phone.

Updates go over the air, with one catch: an OTA can't ship native code, so a new native dependency means a real build. That's why the usage ring in the composer is two half circles instead of an SVG library.

## What it grew into

A shared memory note per profile, injected into the system prompt and synced every minute. A Board with four columns (needs you, working, finished, failed) to see every running agent at a glance. Projects, to group conversations across folders, with a folder browser. An importer for transcripts from another coding agent. The theme and a few other settings follow me from machine to machine. A ring on the phone that shows how much of my subscription limit is used.

Updates too: on a linked machine, `opencode upgrade` downloads the new build from central instead of from the internet. I publish the six platform builds with a script, by hand. The upgrade restarts opencode afterwards, which ends whatever conversation was running, so I learned to do it between two prompts.

That's about 18,600 lines of TypeScript: 2,200 in the server, 9,100 in the web UI and 7,200 in the app. Central doesn't log HTTP requests yet, and sync errors only show up at debug level. When something is off I'm guessing more than I'd like.
