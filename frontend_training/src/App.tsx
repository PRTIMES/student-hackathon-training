import './App.css'


function TodoButton(){
  return (
    <button className="todo-button">
      追加
    </button>
  )
}

export default function App() {
  return(
    <div>
      <h1>TODOアプリ</h1>
      <input type="text" placeholder="TODOを入力" />
      <TodoButton />
    </div>
  )
}
