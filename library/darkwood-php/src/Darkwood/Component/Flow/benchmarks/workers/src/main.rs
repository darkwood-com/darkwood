use serde_json::{json, Value};
use std::io::{self, BufRead, Write};
fn cpu(n: u64) -> u64 {
    (0..n).fold(1, |x, _| (x * 48271 + 17) % 1000000007)
}
fn main() -> io::Result<()> {
    for line in io::stdin().lock().lines() {
        let a: Value = serde_json::from_str(&line?)?;
        let n = a["data"].as_u64().filter(|n| *n <= 100000000);
        if a["v"] != 1 || a["op"] != "cpu" || n.is_none() {
            break;
        }
        println!(
            "{}",
            json!({"v":1,"id":a["id"],"result":cpu(n.unwrap()),"error":null})
        );
        io::stdout().flush()?;
    }
    Ok(())
}
#[test]
fn seed() {
    assert_eq!(cpu(1), 48288);
}
