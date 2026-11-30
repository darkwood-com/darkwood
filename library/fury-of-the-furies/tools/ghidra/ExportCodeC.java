// After auto-analysis: every function whose entry lies in [start, end) decompiled, in address order,
// into one C file, and an index of entries, body sizes and decompile status (JSON). Copied from
// Hellcats Over the Pacific (tools/leyte/ghidra/ExportLeyteC.java) with the start offset and title
// required instead of defaulting to the Leyte overlay's.
// Args: the C output path, the index output path, the code end, the code start (hex offsets), title.
//@category Fury
import ghidra.app.decompiler.DecompInterface;
import ghidra.app.decompiler.DecompileResults;
import ghidra.app.script.GhidraScript;
import ghidra.program.model.listing.Function;
import java.io.PrintWriter;
import java.util.ArrayList;
import java.util.List;

public class ExportCodeC extends GhidraScript {
	@Override
	public void run() throws Exception {
		String[] args = getScriptArgs();
		long end = Long.decode(args[2]);
		long start = Long.decode(args[3]);
		String title = args[4];
		DecompInterface d = new DecompInterface();
		d.openProgram(currentProgram);
		List<Function> fs = new ArrayList<>();
		for (Function f : currentProgram.getFunctionManager().getFunctions(true)) {
			long e = f.getEntryPoint().getOffset();
			if (e >= start && e < end) fs.add(f);
		}
		int ok = 0;
		try (PrintWriter c = new PrintWriter(args[0], "UTF-8"); PrintWriter idx = new PrintWriter(args[1], "UTF-8")) {
			c.println("// " + title + ", Ghidra " + getGhidraVersion()
					+ " headless: " + currentProgram.getLanguageID() + ", raw binary at base 0 (resource offsets), tools/ghidra.");
			idx.println("[");
			for (int i = 0; i < fs.size(); i++) {
				Function f = fs.get(i);
				DecompileResults r = d.decompileFunction(f, 120, monitor);
				boolean good = r != null && r.decompileCompleted();
				if (good) ok++;
				c.println();
				c.println("// " + f.getName() + " @ 0x" + Long.toHexString(f.getEntryPoint().getOffset()));
				c.println(good ? r.getDecompiledFunction().getC() : "// decompilation failed: " + (r == null ? "null" : r.getErrorMessage()));
				// What the function calls: traps (functions in the TRAPS block) and code, by name.
				StringBuilder traps = new StringBuilder(), calls = new StringBuilder();
				for (Function callee : f.getCalledFunctions(monitor)) {
					long a = callee.getEntryPoint().getOffset();
					StringBuilder sb = a >= 0xF00000L && a < 0xF02000L ? traps : calls;
					sb.append(sb.length() > 0 ? ", " : "").append("\"").append(callee.getName()).append("\"");
				}
				idx.println(String.format("  {\"name\": \"%s\", \"entry\": \"0x%x\", \"size\": %d, \"decompiled\": %s, \"traps\": [%s], \"calls\": [%s]}%s",
						f.getName(), f.getEntryPoint().getOffset(), f.getBody().getNumAddresses(), good, traps, calls, i + 1 < fs.size() ? "," : ""));
			}
			idx.println("]");
		}
		println("exported " + fs.size() + " functions, " + ok + " decompiled");
	}
}
