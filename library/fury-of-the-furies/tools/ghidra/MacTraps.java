// Before auto-analysis: the program switched to the 68000:BE:32:MacAline language
// (tools/ghidra/language, installed by install_language.php), then an empty
// memory block TRAPS at 0xF00000 and, for every trap word Apple's Traps.a names
// (tools/ghidra/mac_traps.json), a function at 0xF00000 + (word & 0xFFF) * 2 carrying the trap's
// name, which every A-line call in the code then targets. Where Traps.a gives several names for
// one word the first is used; OS traps with flag bits set fall back to the plain trap's name.
// Args: the mac_traps.json path.
//@category Fury
import ghidra.app.script.GhidraScript;
import ghidra.program.model.address.Address;
import ghidra.program.model.address.AddressSet;
import ghidra.program.model.lang.CompilerSpecID;
import ghidra.program.model.lang.Language;
import ghidra.program.model.lang.LanguageID;
import ghidra.program.model.symbol.SourceType;
import ghidra.program.util.DefaultLanguageService;
import java.nio.file.Files;
import java.nio.file.Paths;
import java.util.HashMap;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

public class MacTraps extends GhidraScript {
	@Override
	public void run() throws Exception {
		// analyzeHeadless checks -processor before user extensions are loaded, so the program is
		// imported as 68000:BE:32:default and switched here (same registers: a direct switch).
		Language mac = DefaultLanguageService.getLanguageService().getLanguage(new LanguageID("68000:BE:32:MacAline"));
		if (!currentProgram.getLanguageID().equals(mac.getLanguageID())) {
			currentProgram.setLanguage(mac, new CompilerSpecID("default"), true, monitor);
			println("language switched to " + mac.getLanguageID());
		}
		String json = new String(Files.readAllBytes(Paths.get(getScriptArgs()[0])), "UTF-8");
		Map<Integer, String> names = new HashMap<>();
		Matcher m = Pattern.compile("\"0x([0-9A-F]{4})\":\\s*\\[\\s*\"(_\\w+)\"").matcher(json);
		while (m.find()) names.put(Integer.parseInt(m.group(1), 16), m.group(2));
		currentProgram.getMemory().createUninitializedBlock("TRAPS", toAddr(0xF00000), 0x2000, false);
		int n = 0;
		for (int low = 0; low < 0x1000; low++) {
			int word = 0xA000 | low;
			String name = names.get(word);
			if (name == null && (low & 0x800) == 0) name = names.get(word & 0xF8FF); // OS trap flags
			if (name == null && (low & 0x800) != 0) name = names.get(word & 0xFBFF); // auto-pop bit
			if (name == null) name = String.format("_Trap_%04X", word);
			else if (!names.containsKey(word)) name = name + String.format("_%04X", word);
			Address a = toAddr(0xF00000 + low * 2);
			currentProgram.getFunctionManager().createFunction(name, a, new AddressSet(a), SourceType.USER_DEFINED);
			n++;
		}
		println("trap functions created: " + n + " (" + names.size() + " named words)");
	}
}
