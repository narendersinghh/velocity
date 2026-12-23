-- Safe to run again at any time.
-- todo: 0 nothing to do, 1 wants an issue, 2 its issue wants fresh numbers. busy: nobody else may take the row before this time.
-- issue: 0 none yet, -1 deleted on GitHub. next, ver: what the issue already shows.
-- proven is always 1 for new rows and sproven is no longer used. Both stay, so the live database needs no change.
CREATE TABLE IF NOT EXISTS problems(
	id TEXT PRIMARY KEY,type TEXT NOT NULL,msg TEXT NOT NULL,file TEXT NOT NULL,page TEXT NOT NULL,browser TEXT NOT NULL,feature TEXT NOT NULL,
	proven INTEGER NOT NULL,fixed INTEGER NOT NULL,sites INTEGER NOT NULL DEFAULT 1,nets INTEGER NOT NULL DEFAULT 1,first INTEGER NOT NULL,last INTEGER NOT NULL,
	issue INTEGER NOT NULL DEFAULT 0,todo INTEGER NOT NULL DEFAULT 0,busy INTEGER NOT NULL DEFAULT 0,tries INTEGER NOT NULL DEFAULT 0,
	next INTEGER NOT NULL DEFAULT 0,sproven INTEGER NOT NULL DEFAULT 0,ver INTEGER NOT NULL DEFAULT 0) WITHOUT ROWID;
CREATE INDEX IF NOT EXISTS problems_todo ON problems(todo DESC,nets DESC) WHERE todo>0;
CREATE TABLE IF NOT EXISTS sightings(
	problem TEXT NOT NULL,site TEXT NOT NULL,net TEXT NOT NULL,ver TEXT NOT NULL,vnum INTEGER NOT NULL,wp TEXT NOT NULL,php TEXT NOT NULL,theme TEXT NOT NULL,
	features TEXT NOT NULL,plugins TEXT NOT NULL,proven INTEGER NOT NULL,fixed INTEGER NOT NULL,last INTEGER NOT NULL,PRIMARY KEY(problem,site)) WITHOUT ROWID;
CREATE INDEX IF NOT EXISTS sightings_net ON sightings(problem,net);
CREATE INDEX IF NOT EXISTS sightings_last ON sightings(last);
-- salt: key for the network codes. wait: no GitHub calls before this time. n:<day>: issues opened. q:<day>:<network>: reports stored.
CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY,n INTEGER NOT NULL DEFAULT 0,v TEXT NOT NULL DEFAULT '') WITHOUT ROWID;
