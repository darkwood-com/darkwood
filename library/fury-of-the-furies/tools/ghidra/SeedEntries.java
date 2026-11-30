// Before auto-analysis: a function at every seed offset (one hex offset a line), so analysis reaches
// the rest of the segment through their calls. Copied from Hellcats Over the Pacific
// (tools/leyte/ghidra/SeedLeyteOverlay.java); only the class name and comments differ.
// Args: the seed file.
//@category Fury
import ghidra.app.script.GhidraScript;
import ghidra.program.model.address.Address;
import java.nio.file.Files;
import java.nio.file.Paths;

public class SeedEntries extends GhidraScript {
	@Override
	public void run() throws Exception {
		int n = 0;
		for (String line : Files.readAllLines(Paths.get(getScriptArgs()[0]))) {
			line = line.trim();
			if (line.isEmpty()) continue;
			Address a = toAddr(Long.decode(line));
			disassemble(a);
			if (getFunctionAt(a) == null && createFunction(a, null) != null) n++;
		}
		println("seeded " + n + " functions");
	}
}
