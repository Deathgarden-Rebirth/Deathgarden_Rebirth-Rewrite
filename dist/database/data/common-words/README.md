# Common words

Frequent everyday words per language, used by the Profanity Terms admin page to warn when a new filter entry
would block normal chat (e.g. the English "die" blocking the German article "die"). Every message is checked
against every language, so a single word that is harmless in one language must not be a blocked entry in another.

Each file holds the most frequent words of one language plus a few game chat words added by hand
(die, kill, noob, trash, gift, slut, prick ...). Words that the same language's shipped block lists match were removed.

The frequency data comes from [FrequencyWords](https://github.com/hermitdave/FrequencyWords) by Hermit Dave
(OpenSubtitles 2018, Japanese 2016), licensed under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/).
These derived lists are shared under the same license.

The sample sentences used for the same warning are in `../sample-sentences/`.
